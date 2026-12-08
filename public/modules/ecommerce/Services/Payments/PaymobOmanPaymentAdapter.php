<?php

namespace Modules\Ecommerce\Services\Payments;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Entities\EcommercePaymentAttempt;
use Modules\Ecommerce\Services\Payments\Contracts\PaymentProviderAdapter;
use Modules\Ecommerce\Services\Payments\Contracts\WebhookPaymentProviderAdapter;

class PaymobOmanPaymentAdapter implements PaymentProviderAdapter, WebhookPaymentProviderAdapter
{
    private const BASE_URL = 'https://oman.paymob.com';

    public function __construct(private PaymentProviderCredentials $credentials)
    {
    }

    public function provider(): string
    {
        return 'paymoboman';
    }

    public function initiate(EcommercePaymentAttempt $attempt): array
    {
        $credentials = $this->credentials();
        if (strtoupper($attempt->currency_code) !== 'OMR') {
            throw ValidationException::withMessages([
                'payment_mode' => __('db.Paymob Oman requires OMR'),
            ]);
        }

        $sale = $attempt->sale()->firstOrFail();
        if (trim((string) $sale->billing_phone) === '') {
            throw ValidationException::withMessages([
                'billing_phone' => __('db.Phone number is required for Paymob Oman'),
            ]);
        }

        $amountMinor = $this->minorAmount($attempt);
        $integrationIds = $this->integrationIds($credentials);
        if (!$integrationIds) {
            throw ValidationException::withMessages([
                'payment_mode' => __('db.Paymob Oman Integration IDs are invalid'),
            ]);
        }

        [$firstName, $lastName] = $this->splitName((string) $sale->billing_name);
        $body = [
            'amount' => $amountMinor,
            'currency' => 'OMR',
            'payment_methods' => $integrationIds,
            'items' => [[
                'name' => app_identity() . ' Order ' . $sale->reference_no,
                'amount' => $amountMinor,
                'description' => 'Online order ' . $sale->reference_no,
                'quantity' => 1,
            ]],
            'billing_data' => [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => (string) $sale->billing_email,
                'phone_number' => (string) $sale->billing_phone,
                'apartment' => 'NA',
                'floor' => 'NA',
                'street' => $this->valueOrNa($sale->billing_address),
                'building' => 'NA',
                'city' => $this->valueOrNa($sale->billing_city),
                'country' => $this->paymobCountry((string) $sale->billing_country),
                'state' => $this->valueOrNa($sale->billing_state),
                'postal_code' => $this->valueOrNa($sale->billing_zip),
            ],
            'special_reference' => $attempt->public_id,
            'expiration' => 1800,
            'notification_url' => route('ecommerce.payment.webhook', ['provider' => $this->provider()]),
            'redirection_url' => route('ecommerce.payment.return', [
                'provider' => $this->provider(),
                'attempt' => $attempt->public_id,
            ]),
            'extras' => [
                'ecommerce_payment_attempt' => $attempt->public_id,
                'sale_reference' => $sale->reference_no,
            ],
        ];

        try {
            $response = Http::timeout(25)
                ->withHeaders([
                    'Authorization' => 'Token ' . $credentials['secret_key'],
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post(self::BASE_URL . '/v1/intention/', $body);
        } catch (\Throwable $exception) {
            throw new ProviderCreationException(
                __('db.Paymob creation outcome is unknown; reconcile the reserved reference before retrying'),
                true,
                $exception
            );
        }

        $json = $response->json() ?: [];
        if ($response->status() !== 201 || empty($json['client_secret']) || empty($json['intention_order_id'])) {
            Log::warning('Ecommerce Paymob Oman intention failed', [
                'attempt' => $attempt->public_id,
                'status' => $response->status(),
                'detail' => $json['detail'] ?? $json['message'] ?? null,
            ]);
            // A 5xx, conflict, or a nominally successful but incomplete body
            // can mean the intention exists even though we cannot persist its
            // client secret. Never issue a second create for that reservation.
            $uncertain = $response->serverError() || $response->status() === 409 || $response->successful();
            throw new ProviderCreationException(
                (string) ($json['detail'] ?? $json['message'] ?? __('db.Unable to create Paymob Oman checkout')),
                $uncertain
            );
        }

        return [
            'provider_reference' => (string) $json['intention_order_id'],
            'provider_order_id' => (string) $json['intention_order_id'],
            'intention_id' => $json['id'] ?? null,
            'redirect_url' => self::BASE_URL . '/unifiedcheckout/?publicKey=' . urlencode($credentials['public_key'])
                . '&clientSecret=' . urlencode($json['client_secret']),
        ];
    }

    /**
     * Paymob's transaction-processed webhook is the source of truth. The
     * browser response callback must not complete the SalePro order.
     */
    public function verify(EcommercePaymentAttempt $attempt, array $payload): array
    {
        throw ValidationException::withMessages([
            'payment' => __('db.Paymob Oman payment is awaiting verified webhook confirmation'),
        ]);
    }

    public function webhook(Request $request): array
    {
        $credentials = $this->credentials();
        $type = strtoupper((string) $request->input('type', ''));

        // Paymob may send card-token events to the same notification endpoint.
        // They are unrelated to order settlement and must not mutate the sale.
        if ($type !== '' && $type !== 'TRANSACTION') {
            return ['status' => 'ignored', 'attempt' => null];
        }

        $object = $request->input('obj', []);
        $received = (string) ($request->query('hmac') ?: $request->input('hmac', ''));
        if (!is_array($object) || !$object || $received === '') {
            throw ValidationException::withMessages(['payment' => __('db.Invalid Paymob callback')]);
        }

        $expected = hash_hmac('sha512', $this->hmacString($object), $credentials['hmac_secret']);
        if (!hash_equals(strtolower($expected), strtolower($received))) {
            Log::warning('Ecommerce Paymob Oman callback HMAC mismatch');
            throw ValidationException::withMessages(['payment' => __('db.Invalid Paymob callback signature')]);
        }

        $orderId = (string) data_get($object, 'order.id', '');
        $attempt = $orderId !== ''
            ? EcommercePaymentAttempt::query()
                ->where('provider', $this->provider())
                ->where('provider_reference', $orderId)
                ->first()
            : null;

        if (!$attempt) {
            $merchantReference = (string) data_get($object, 'order.merchant_order_id', '');
            if ($merchantReference === '') {
                $merchantReference = (string) data_get($object, 'payment_key_claims.extra.ecommerce_payment_attempt', '');
            }
            if ($merchantReference !== '') {
                $attempt = EcommercePaymentAttempt::query()
                    ->where('provider', $this->provider())
                    ->where('public_id', $merchantReference)
                    ->first();
            }
        }

        if (!$attempt) {
            throw ValidationException::withMessages(['payment' => __('db.Unknown Paymob payment reference')]);
        }

        $integrationId = (int) ($object['integration_id'] ?? 0);
        if ($integrationId < 1 || !in_array($integrationId, $this->integrationIds($credentials), true)) {
            throw ValidationException::withMessages(['payment' => __('db.Invalid Paymob callback integration')]);
        }

        $amountMinor = (int) ($object['amount_cents'] ?? -1);
        if ($amountMinor !== $this->minorAmount($attempt)) {
            throw ValidationException::withMessages(['amount' => __('db.Payment amount does not match order')]);
        }
        if (strtoupper((string) ($object['currency'] ?? '')) !== $attempt->currency_code) {
            throw ValidationException::withMessages(['currency' => __('db.Payment currency does not match order')]);
        }

        // Refund/void callbacks concern a previously completed transaction and
        // must not turn an already-paid ecommerce attempt into a new payment.
        if ($this->boolValue($object['is_refunded'] ?? false) || $this->boolValue($object['is_voided'] ?? false)) {
            return ['status' => 'ignored', 'attempt' => $attempt];
        }

        $pending = $this->boolValue($object['pending'] ?? null, true);
        $errorOccurred = $this->boolValue($object['error_occured'] ?? null, true);
        $success = $this->boolValue($object['success'] ?? false) && !$pending && !$errorOccurred;

        if ($success) {
            $transactionId = (string) ($object['id'] ?? '');
            if ($transactionId === '') {
                throw ValidationException::withMessages([
                    'payment' => __('db.Invalid Paymob callback'),
                ]);
            }

            return [
                'status' => 'paid',
                'attempt' => $attempt,
                'transaction_id' => $transactionId,
                'amount' => bcdiv(
                    (string) $amountMinor,
                    bcpow('10', (string) ((int) $attempt->minor_unit), 0),
                    (int) $attempt->minor_unit
                ),
                'currency' => strtoupper((string) $object['currency']),
                'evidence' => [
                    'verified' => true,
                    'provider' => 'paymoboman',
                    'hmac' => true,
                    'order_id' => $orderId,
                    'integration_id' => $object['integration_id'] ?? null,
                    'success' => true,
                ],
            ];
        }

        // One Paymob intention can expose multiple configured payment methods.
        // A failed transaction for one method must not terminalize the shared
        // order attempt before a later HMAC-verified success from another method.
        if (!$pending) {
            Log::info('Paymob Oman transaction failed; keeping intention pending for alternate methods', [
                'attempt' => $attempt->public_id,
                'transaction_id' => $object['id'] ?? null,
                'integration_id' => $integrationId,
            ]);
        }

        return ['status' => 'pending', 'attempt' => $attempt];
    }

    private function credentials(): array
    {
        $credentials = $this->credentials->get('Paymob Oman');
        foreach (['secret_key', 'public_key', 'integration_ids', 'hmac_secret'] as $key) {
            if (empty($credentials[$key])) {
                throw ValidationException::withMessages([
                    'payment_mode' => __('db.Paymob Oman credentials are incomplete'),
                ]);
            }
        }
        return $credentials;
    }

    private function hmacString(array $object): string
    {
        $value = fn (string $key, mixed $default = '') => match ($key) {
            'order.id' => data_get($object, 'order.id', $default),
            'source_data.pan' => data_get($object, 'source_data.pan', $default),
            'source_data.sub_type' => data_get($object, 'source_data.sub_type', $default),
            'source_data.type' => data_get($object, 'source_data.type', $default),
            default => $object[$key] ?? $default,
        };

        $keys = [
            'amount_cents', 'created_at', 'currency', 'error_occured',
            'has_parent_transaction', 'id', 'integration_id', 'is_3d_secure',
            'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
            'is_voided', 'order.id', 'owner', 'pending', 'source_data.pan',
            'source_data.sub_type', 'source_data.type', 'success',
        ];

        return implode('', array_map(function (string $key) use ($value) {
            $item = $value($key);
            if (is_bool($item)) {
                return $item ? 'true' : 'false';
            }
            return $item === null ? '' : (string) $item;
        }, $keys));
    }

    private function integrationIds(array $credentials): array
    {
        return array_values(array_unique(array_filter(array_map(
            'intval',
            preg_split('/[|,\s]+/', (string) ($credentials['integration_ids'] ?? '')) ?: []
        ))));
    }


    private function boolValue(mixed $value, bool $default = false): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 't', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($normalized, ['0', 'false', 'f', 'no', 'off', ''], true)) {
                return false;
            }
        }
        return $default;
    }

    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];
        $first = $parts[0] ?? 'Customer';
        $last = $parts[1] ?? 'Customer';
        return [$first !== '' ? $first : 'Customer', $last !== '' ? $last : 'Customer'];
    }

    private function valueOrNa(mixed $value): string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : 'NA';
    }

    private function paymobCountry(string $country): string
    {
        $country = strtoupper(trim($country));
        if (in_array($country, ['OM', 'OMN', 'OMAN'], true)) {
            return 'OM';
        }
        return $country !== '' ? $country : 'OM';
    }

    private function minorAmount(EcommercePaymentAttempt $attempt): int
    {
        return (int) bcmul(
            (string) $attempt->provider_amount,
            bcpow('10', (string) ((int) $attempt->minor_unit), 0),
            0
        );
    }
}

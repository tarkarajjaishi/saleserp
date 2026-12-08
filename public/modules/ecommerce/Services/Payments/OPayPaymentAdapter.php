<?php

namespace Modules\Ecommerce\Services\Payments;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Entities\EcommercePaymentAttempt;
use Modules\Ecommerce\Services\Payments\Contracts\PaymentProviderAdapter;
use Modules\Ecommerce\Services\Payments\Contracts\WebhookPaymentProviderAdapter;

class OPayPaymentAdapter implements PaymentProviderAdapter, WebhookPaymentProviderAdapter
{
    public function __construct(private PaymentProviderCredentials $credentials)
    {
    }

    public function provider(): string
    {
        return 'opay';
    }

    public function initiate(EcommercePaymentAttempt $attempt): array
    {
        $credentials = $this->credentials();
        $country = strtoupper($credentials['country'] ?? 'NG');
        if ($country === 'NG' && strtoupper($attempt->currency_code) !== 'NGN') {
            throw ValidationException::withMessages([
                'payment_mode' => __('db.OPay Nigeria Cashier requires NGN'),
            ]);
        }

        $reference = 'ECOM-' . str_replace('-', '', $attempt->public_id);
        $sale = $attempt->sale()->firstOrFail();
        $body = [
            'country' => $country,
            'reference' => $reference,
            'amount' => [
                'total' => $this->minorAmount($attempt),
                'currency' => strtoupper($attempt->currency_code),
            ],
            'callbackUrl' => route('ecommerce.payment.webhook', ['provider' => $this->provider()]),
            'returnUrl' => route('ecommerce.payment.return', [
                'provider' => $this->provider(),
                'attempt' => $attempt->public_id,
            ]),
            'cancelUrl' => route('ecommerce.payment.return', [
                'provider' => $this->provider(),
                'attempt' => $attempt->public_id,
                'cancelled' => 1,
            ]),
            'customerVisitSource' => 'BROWSER',
            'expireAt' => 30,
            'product' => [
                'name' => app_identity() . ' Order ' . $sale->reference_no,
                'description' => 'Online order ' . $sale->reference_no,
                'reference' => $sale->reference_no,
            ],
            'userInfo' => array_filter([
                'userId' => (string) $sale->customer_id,
                'userName' => $sale->billing_name,
                'userEmail' => $sale->billing_email,
                'userMobile' => $sale->billing_phone,
            ], fn ($value) => $value !== null && $value !== ''),
        ];

        try {
            $response = Http::timeout(25)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $credentials['public_key'],
                    'MerchantId' => $credentials['merchant_id'],
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post($this->baseUrl($credentials) . '/api/v1/international/cashier/create', $body);
        } catch (\Throwable $exception) {
            throw new ProviderCreationException(
                __('db.OPay creation outcome is unknown; reconcile the reserved reference before retrying'),
                true,
                $exception
            );
        }

        $json = $response->json() ?: [];
        if (!$response->successful() || ($json['code'] ?? '') !== '00000' || empty($json['data']['cashierUrl'])) {
            Log::warning('Ecommerce OPay create failed', [
                'attempt' => $attempt->public_id,
                'status' => $response->status(),
                'code' => $json['code'] ?? null,
                'message' => $json['message'] ?? null,
            ]);
            $uncertain = $response->serverError() || (string) ($json['code'] ?? '') === '02004';
            throw new ProviderCreationException(
                (string) ($json['message'] ?? __('db.Unable to create OPay checkout')),
                $uncertain
            );
        }

        return [
            'provider_reference' => $reference,
            'provider_order_id' => $json['data']['orderNo'] ?? null,
            'redirect_url' => $json['data']['cashierUrl'],
        ];
    }

    /**
     * Browser completion is intentionally server-verified instead of trusting
     * redirect parameters. This method exists for the common provider contract.
     */
    public function verify(EcommercePaymentAttempt $attempt, array $payload): array
    {
        $status = $this->queryStatus($attempt);
        if ($status['status'] !== 'paid' || empty($status['transaction_id'])) {
            throw ValidationException::withMessages([
                'payment' => __('db.OPay payment has not been confirmed'),
            ]);
        }

        return [
            'transaction_id' => $status['transaction_id'],
            'amount' => (string) $attempt->provider_amount,
            'currency' => $attempt->currency_code,
            'evidence' => [
                'verified' => true,
                'provider' => 'opay',
                'verification' => 'server_status',
                'status' => $status['provider_status'],
            ],
        ];
    }

    public function webhook(Request $request): array
    {
        $credentials = $this->credentials();
        $body = $request->all();
        $payload = $body['payload'] ?? [];
        $received = (string) ($body['sha512'] ?? '');

        if (!is_array($payload) || !$payload || $received === '') {
            throw ValidationException::withMessages(['payment' => __('db.Invalid OPay callback')]);
        }

        $expected = hash_hmac('sha3-512', $this->callbackSignaturePayload($payload), $credentials['secret_key']);
        if (!hash_equals(strtolower($expected), strtolower($received))) {
            Log::warning('Ecommerce OPay callback signature mismatch');
            throw ValidationException::withMessages(['payment' => __('db.Invalid OPay callback signature')]);
        }

        $reference = (string) ($payload['reference'] ?? '');
        $attempt = EcommercePaymentAttempt::query()
            ->where('provider', $this->provider())
            ->where('provider_reference', $reference)
            ->first();

        if (!$attempt) {
            throw ValidationException::withMessages(['payment' => __('db.Unknown OPay payment reference')]);
        }

        $expectedMinor = $this->minorAmount($attempt);
        if (isset($payload['amount']) && (int) $payload['amount'] !== $expectedMinor) {
            throw ValidationException::withMessages(['amount' => __('db.Payment amount does not match order')]);
        }
        if (isset($payload['currency']) && strtoupper((string) $payload['currency']) !== $attempt->currency_code) {
            throw ValidationException::withMessages(['currency' => __('db.Payment currency does not match order')]);
        }

        if ($this->isTruthy($payload['refunded'] ?? false)) {
            return ['status' => 'ignored', 'attempt' => $attempt];
        }

        $providerStatus = strtoupper((string) ($payload['status'] ?? 'PENDING'));
        if ($providerStatus === 'SUCCESS') {
            // OPay explicitly recommends cross-checking callbacks with the
            // Cashier Status API before changing merchant order state.
            $status = $this->queryStatus($attempt);
            if ($status['status'] !== 'paid') {
                // Returning a non-2xx response makes OPay retry the callback.
                // Do not acknowledge a SUCCESS callback until the independent
                // status API confirms the same payment.
                throw ValidationException::withMessages([
                    'payment' => __('db.OPay payment has not been confirmed'),
                ]);
            }

            $transactionId = (string) ($payload['transactionId'] ?? $status['transaction_id'] ?? '');
            if ($transactionId === '') {
                throw ValidationException::withMessages([
                    'payment' => __('db.OPay payment has not been confirmed'),
                ]);
            }

            return [
                'status' => 'paid',
                'attempt' => $attempt,
                'transaction_id' => $transactionId,
                'amount' => (string) $attempt->provider_amount,
                'currency' => $attempt->currency_code,
                'evidence' => [
                    'verified' => true,
                    'provider' => 'opay',
                    'callback_signature' => true,
                    'server_status' => true,
                    'callback_status' => $providerStatus,
                    'status' => $status['provider_status'],
                    'reference' => $reference,
                ],
            ];
        }

        if (in_array($providerStatus, ['FAIL', 'CLOSE'], true)) {
            return [
                'status' => 'failed',
                'attempt' => $attempt,
                'reason' => 'OPay status: ' . $providerStatus,
            ];
        }

        return ['status' => 'pending', 'attempt' => $attempt];
    }

    private function queryStatus(EcommercePaymentAttempt $attempt): array
    {
        $credentials = $this->credentials();
        $body = [
            'country' => strtoupper($credentials['country'] ?? 'NG'),
            'reference' => (string) $attempt->provider_reference,
        ];
        $jsonBody = json_encode($body, JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha512', $jsonBody, $credentials['secret_key']);

        $response = Http::timeout(20)
            ->withHeaders([
                'Authorization' => 'Bearer ' . $signature,
                'MerchantId' => $credentials['merchant_id'],
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])
            ->post($this->baseUrl($credentials) . '/api/v1/international/cashier/status', $body);

        $json = $response->json() ?: [];
        if (!$response->successful() || ($json['code'] ?? '') !== '00000') {
            Log::warning('Ecommerce OPay status query failed', [
                'attempt' => $attempt->public_id,
                'status' => $response->status(),
                'code' => $json['code'] ?? null,
            ]);
            return ['status' => 'pending', 'provider_status' => 'UNKNOWN', 'transaction_id' => null];
        }

        $data = $json['data'] ?? [];
        $providerStatus = strtoupper((string) ($data['status'] ?? $data['orderStatus'] ?? 'PENDING'));

        if ($providerStatus === 'SUCCESS') {
            $amount = data_get($data, 'amount.total');
            $currency = strtoupper((string) data_get($data, 'amount.currency', ''));
            if ($amount === null || (int) $amount !== $this->minorAmount($attempt)) {
                throw ValidationException::withMessages([
                    'amount' => __('db.Payment amount does not match order'),
                ]);
            }
            if ($currency === '' || $currency !== strtoupper($attempt->currency_code)) {
                throw ValidationException::withMessages([
                    'currency' => __('db.Payment currency does not match order'),
                ]);
            }
        }

        $status = $providerStatus === 'SUCCESS'
            ? 'paid'
            : (in_array($providerStatus, ['FAIL', 'CLOSE'], true) ? 'failed' : 'pending');

        return [
            'status' => $status,
            'provider_status' => $providerStatus,
            // Do not substitute the Cashier order number for the actual
            // transaction id. Otherwise a browser status recovery could settle
            // with orderNo and the later signed callback would legitimately
            // carry a different transactionId, defeating duplicate delivery
            // idempotency.
            'transaction_id' => (string) ($data['transactionId'] ?? ''),
        ];
    }


    private function callbackSignaturePayload(array $payload): string
    {
        return sprintf(
            '{Amount:"%s",Currency:"%s",Reference:"%s",Refunded:%s,Status:"%s",Timestamp:"%s",Token:"%s",TransactionID:"%s"}',
            (string) ($payload['amount'] ?? ''),
            (string) ($payload['currency'] ?? ''),
            (string) ($payload['reference'] ?? ''),
            $this->isTruthy($payload['refunded'] ?? false) ? 't' : 'f',
            (string) ($payload['status'] ?? ''),
            (string) ($payload['timestamp'] ?? ''),
            (string) ($payload['token'] ?? ''),
            (string) ($payload['transactionId'] ?? '')
        );
    }

    private function isTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 't', 'yes'], true);
    }

    private function credentials(): array
    {
        $credentials = $this->credentials->get('OPay');
        foreach (['merchant_id', 'public_key', 'secret_key'] as $key) {
            if (empty($credentials[$key])) {
                throw ValidationException::withMessages([
                    'payment_mode' => __('db.OPay credentials are incomplete'),
                ]);
            }
        }
        return $credentials;
    }

    private function baseUrl(array $credentials): string
    {
        return strtolower($credentials['mode'] ?? 'test') === 'live'
            ? 'https://liveapi.opaycheckout.com'
            : 'https://testapi.opaycheckout.com';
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

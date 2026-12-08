<?php

namespace App\Services\Payment;

use App\Models\ExternalService;
use App\Models\PosPaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Provider-specific initiation and authoritative status reads for POS. */
final class PosGatewayProvider
{
    private const LEGACY = [
        'stripe' => StripeService::class,
        'mtnmomo' => MtnMoMoService::class,
        'payhere' => PayHereService::class,
        'moyasar' => MoyasarService::class,
        'opay' => OPayService::class,
        'paymob-oman' => PaymobOmanService::class,
    ];

    public function start(string $gateway, PosPaymentAttempt $attempt, ExternalService $service, Request $request): array
    {
        $credentials = $this->credentials($service);
        if (isset(self::LEGACY[$gateway])) {
            $baseCurrencyId = DB::table('general_settings')->value('currency');
            $baseCurrency = strtoupper((string) DB::table('currencies')->where('id', $baseCurrencyId)->value('code'));
            if ($baseCurrency !== $attempt->currency) {
                throw new \RuntimeException('POS sale currency must match the gateway currency.');
            }
            if ($gateway === 'stripe'
                && in_array(strtolower($attempt->currency), StripeService::ZERO_DECIMAL_CURRENCIES, true)
                && bccomp((string) $attempt->expected_amount, (string) (int) $attempt->expected_amount, 4) !== 0) {
                throw new \RuntimeException('Stripe requires a whole amount for this currency.');
            }
            if ($gateway === 'mtnmomo'
                && (strtolower($credentials['Mode'] ?? 'sandbox') === 'sandbox' && $attempt->currency !== 'EUR'
                    || bccomp((string) $attempt->expected_amount, (string) ceil((float) $attempt->expected_amount), 4) !== 0)) {
                throw new \RuntimeException('MTN MoMo sandbox requires EUR and whole-number amounts.');
            }
            $request->merge([
                'amount' => (string) $attempt->expected_amount,
                'order_id' => $attempt->attempt_uuid,
                'phone' => $request->input('customer_phone'),
            ]);
            $response = (new (self::LEGACY[$gateway]))->push($request);
            $data = $response->getData(true);
            if ($response->getStatusCode() >= 400 || !($data['success'] ?? false)) {
                throw new \RuntimeException((string) ($data['message'] ?? 'Gateway initiation failed.'));
            }
            return [
                'order_id' => $data['order_id'] ?? $data['reference_id'] ?? null,
                'checkout_url' => $data['qr_checkout_url'] ?? null,
                'message' => $data['message'] ?? null,
            ];
        }
        return (new PosHostedGatewayProvider)->start($gateway, $attempt, $credentials, $request);
    }

    public function status(string $gateway, PosPaymentAttempt $attempt, ExternalService $service): array
    {
        $credentials = $this->credentials($service);
        if (isset(self::LEGACY[$gateway])) {
            if ($gateway === 'stripe') {
                return $this->stripeStatus($attempt, $credentials);
            }
            if ($gateway === 'mtnmomo') {
                return $this->mtnStatus($attempt, $credentials);
            }
            // These callbacks verify the provider signature and the amount/currency
            // against a locally initiated reference before writing their cache entry.
            $key = match ($gateway) {
                'payhere' => 'payhere_',
                'paymob-oman' => 'paymob_oman_',
                default => $gateway . '_',
            };
            $cached = Cache::get($key . $attempt->order_id);
            if (!$cached && $gateway === 'opay') {
                $request = Request::create('/', 'POST', ['reference_id' => $attempt->order_id]);
                $result = (new OPayService)->queryStatus($request)->getData(true);
                if (($result['status'] ?? '') === 'success') {
                    return ['status' => 'success', 'amount' => (string) $attempt->expected_amount,
                        'currency' => $attempt->currency, 'payment_id' => $attempt->order_id];
                }
                return $result;
            }
            if ($gateway === 'moyasar') {
                return $this->moyasarStatus($attempt, $credentials);
            }
            if (!$cached) {
                return ['status' => 'pending'];
            }
            $state = $gateway === 'payhere'
                ? match ((string) ($cached['status'] ?? '')) {
                    '2' => 'success', '0' => 'pending', '-1' => 'cancelled', default => 'failed',
                }
                : ($cached['status'] ?? 'pending');
            return [
                'status' => $state,
                'payment_id' => $cached['payment_id'] ?? $cached['transaction_id'] ?? $attempt->order_id,
                'amount' => (string) $attempt->expected_amount,
                'currency' => $attempt->currency,
            ];
        }
        return (new PosHostedGatewayProvider)->status($gateway, $attempt, $credentials);
    }

    public function credentials(ExternalService $service): array
    {
        [$names, $values] = array_pad(explode(';', (string) $service->details, 2), 2, '');
        $keys = array_map('trim', explode(',', $names));
        $data = array_pad(array_map('trim', explode(',', $values)), count($keys), '');
        return array_combine($keys, array_slice($data, 0, count($keys))) ?: [];
    }

    private function stripeStatus(PosPaymentAttempt $attempt, array $credentials): array
    {
        $key = $credentials['Private Key'] ?? $credentials['Secret Key'] ?? '';
        if ($key === '') {
            throw new \RuntimeException('Stripe secret key is missing.');
        }
        \Stripe\Stripe::setApiKey($key);
        $session = \Stripe\Checkout\Session::retrieve($attempt->order_id);
        $currency = strtolower((string) ($session->currency ?? ''));
        $factor = in_array($currency, StripeService::ZERO_DECIMAL_CURRENCIES, true) ? '1' : '100';
        $status = $session->payment_status === 'paid' ? 'success'
            : (in_array($session->status, ['expired', 'canceled'], true) ? 'failed' : 'pending');
        return [
            'status' => $status,
            'amount' => bcdiv((string) ($session->amount_total ?? 0), $factor, 4),
            'currency' => strtoupper($currency),
            'payment_id' => (string) ($session->payment_intent ?? $session->id),
        ];
    }

    private function mtnStatus(PosPaymentAttempt $attempt, array $credentials): array
    {
        $base = strtolower($credentials['Mode'] ?? 'sandbox') === 'live'
            ? 'https://proxy.momoapi.mtn.com' : 'https://sandbox.momodeveloper.mtn.com';
        $subscription = $credentials['subscription_key'] ?? '';
        $token = Http::timeout(20)->withHeaders(['Ocp-Apim-Subscription-Key' => $subscription])
            ->withBasicAuth($credentials['api_user_id'] ?? '', $credentials['api_key'] ?? '')
            ->post($base . '/collection/token/')->json('access_token');
        if (!$token) {
            throw new \RuntimeException('MTN MoMo status authentication failed.');
        }
        $response = Http::timeout(20)->withToken($token)->withHeaders([
            'Ocp-Apim-Subscription-Key' => $subscription,
            'X-Target-Environment' => strtolower($credentials['Mode'] ?? 'sandbox') === 'live' ? 'mtnuganda' : 'sandbox',
        ])->get($base . '/collection/v1_0/requesttopay/' . rawurlencode($attempt->order_id));
        if (!$response->successful()) {
            throw new \RuntimeException('MTN MoMo status lookup failed.');
        }
        $data = $response->json();
        return [
            'status' => match (strtoupper((string) ($data['status'] ?? ''))) {
                'SUCCESSFUL' => 'success', 'FAILED' => 'failed', default => 'pending',
            },
            'amount' => $data['amount'] ?? null,
            'currency' => $data['currency'] ?? null,
            'payment_id' => $data['financialTransactionId'] ?? $attempt->order_id,
        ];
    }

    private function moyasarStatus(PosPaymentAttempt $attempt, array $credentials): array
    {
        $key = $credentials['Secret Key'] ?? '';
        if ($key === '') throw new \RuntimeException('Moyasar secret key is missing.');
        $response = Http::timeout(20)->withBasicAuth($key, '')
            ->get('https://api.moyasar.com/v1/invoices/' . rawurlencode($attempt->order_id));
        if (!$response->successful()) throw new \RuntimeException('Moyasar status lookup failed.');
        $invoice = $response->json();
        return [
            'status' => ($invoice['status'] ?? '') === 'paid' ? 'success'
                : (in_array($invoice['status'] ?? '', ['failed', 'refunded'], true) ? 'failed' : 'pending'),
            'amount' => isset($invoice['amount']) ? bcdiv((string) $invoice['amount'], '100', 4) : null,
            'currency' => $invoice['currency'] ?? null,
            'payment_id' => $invoice['id'] ?? $attempt->order_id,
        ];
    }
}

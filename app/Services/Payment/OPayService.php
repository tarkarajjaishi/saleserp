<?php

namespace App\Services\Payment;

use App\Models\ExternalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OPayService implements PaymentGatewayInterface
{
    private function credentials(): array
    {
        $service = ExternalService::where('name', 'OPay')->first();
        abort_unless($service, 500, 'OPay gateway not configured.');
        $parts = explode(';', (string) $service->details, 2);
        $keys = array_map('trim', explode(',', $parts[0] ?? ''));
        $vals = array_map('trim', explode(',', $parts[1] ?? ''));
        $vals = array_pad($vals, count($keys), '');
        return array_combine($keys, array_slice($vals, 0, count($keys))) ?: [];
    }

    private function baseUrl(array $c): string
    {
        return strtolower($c['Mode'] ?? 'test') === 'live'
            ? 'https://liveapi.opaycheckout.com'
            : 'https://testapi.opaycheckout.com';
    }

    private function currency(): string
    {
        $currencyId = DB::table('general_settings')->value('currency') ?: 1;
        return strtoupper((string) (DB::table('currencies')->where('id', $currencyId)->value('code') ?: 'NGN'));
    }

    private function signedHeaders(array $c, array $body): array
    {
        $json = json_encode($body, JSON_UNESCAPED_SLASHES);
        return [
            'Authorization' => 'Bearer ' . hash_hmac('sha512', $json, $c['Secret_Key']),
            'MerchantId' => $c['Merchant_ID'],
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    public function push(Request $request): JsonResponse
    {
        $request->validate(['amount' => 'required|numeric|min:0.01', 'order_id' => 'nullable|string|max:64']);
        $c = $this->credentials();
        foreach (['Merchant_ID', 'Public_Key', 'Secret_Key'] as $key) {
            if (empty($c[$key])) {
                return response()->json(['success' => false, 'message' => "OPay credential missing: {$key}."], 422);
            }
        }

        $currency = $this->currency();
        $country = strtoupper($c['Country'] ?? 'NG');
        if ($country === 'NG' && $currency !== 'NGN') {
            return response()->json(['success' => false, 'message' => 'OPay Nigeria Cashier requires the transaction currency to be NGN.'], 422);
        }

        $reference = $request->order_id ?: ('SPO-' . now()->format('YmdHisv'));
        $body = [
            'country' => $country,
            'reference' => $reference,
            'amount' => ['total' => (int) round(((float) $request->amount) * 100), 'currency' => $currency],
            'callbackUrl' => route('payment.callback', ['gateway' => 'opay']),
            'returnUrl' => route('payment.success', ['gateway' => 'opay', 'order_id' => $reference]),
            'cancelUrl' => route('payment.failed'),
            'customerVisitSource' => 'BROWSER',
            'expireAt' => 30,
            'product' => ['name' => app_identity() . ' Payment', 'description' => app_identity() . ' POS / online payment', 'reference' => $reference],
        ];

        $response = Http::timeout(25)->withHeaders([
            'Authorization' => 'Bearer ' . $c['Public_Key'],
            'MerchantId' => $c['Merchant_ID'],
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])->post($this->baseUrl($c) . '/api/v1/international/cashier/create', $body);

        $json = $response->json();
        if (!$response->successful() || ($json['code'] ?? '') !== '00000' || empty($json['data']['cashierUrl'])) {
            Log::warning('OPay create failed', ['status' => $response->status(), 'response' => $json]);
            return response()->json(['success' => false, 'message' => $json['message'] ?? 'Unable to create OPay checkout.'], 422);
        }

        Cache::put('opay_pending_' . $reference, ['amount' => $body['amount']['total'], 'currency' => $currency], now()->addMinutes(35));
        return response()->json([
            'success' => true,
            'order_id' => $reference,
            'provider_order_id' => $json['data']['orderNo'] ?? null,
            'qr_checkout_url' => $json['data']['cashierUrl'],
        ]);
    }

    public function queryStatus(Request $request): JsonResponse
    {
        $request->validate(['reference_id' => 'required|string']);
        $reference = $request->reference_id;
        if ($cached = Cache::get('opay_' . $reference)) {
            return response()->json($cached);
        }
        if (!Cache::has('opay_pending_' . $reference)) {
            return response()->json(['status' => 'failed', 'message' => 'Unknown or expired OPay payment reference.'], 404);
        }

        $c = $this->credentials();
        [$response, $data] = $this->fetchStatus($c, $reference);
        if (!$response->successful() || ($response->json('code') ?? '') !== '00000') {
            return response()->json([
                'status' => 'pending',
                'message' => $response->json('message') ?: 'Unable to confirm OPay payment status.',
            ], 202);
        }

        $status = strtoupper((string) ($data['status'] ?? $data['orderStatus'] ?? 'PENDING'));
        $pending = Cache::get('opay_pending_' . $reference);
        if ($status === 'SUCCESS' && !$this->statusAmountMatches($data, $pending)) {
            Log::warning('OPay status amount/currency mismatch', ['reference' => $reference]);
            return response()->json(['status' => 'failed', 'message' => 'OPay payment amount or currency mismatch.'], 422);
        }

        return response()->json([
            'status' => $status === 'SUCCESS' ? 'success' : (in_array($status, ['FAIL', 'CLOSE'], true) ? 'failed' : 'pending'),
            'message' => $response->json('message'),
        ]);
    }

    public function callback(Request $request): JsonResponse
    {
        $c = $this->credentials();
        $body = $request->all();
        $payload = $body['payload'] ?? [];
        $received = (string) ($body['sha512'] ?? '');
        if (!$payload || !$received) {
            return response()->json(['status' => 'invalid_callback'], 400);
        }
        $expected = hash_hmac('sha3-512', $this->callbackSignaturePayload($payload), $c['Secret_Key']);
        if (!hash_equals(strtolower($expected), strtolower($received))) {
            Log::warning('OPay callback signature mismatch');
            return response()->json(['status' => 'signature_mismatch'], 400);
        }

        $reference = (string) ($payload['reference'] ?? '');
        $pending = Cache::get('opay_pending_' . $reference);
        if (!$reference || !$pending) {
            return response()->json(['status' => 'unknown_order'], 400);
        }
        if (isset($payload['amount']) && (int) $payload['amount'] !== (int) $pending['amount']) {
            return response()->json(['status' => 'amount_mismatch'], 400);
        }
        if (isset($payload['currency']) && strtoupper((string) $payload['currency']) !== $pending['currency']) {
            return response()->json(['status' => 'currency_mismatch'], 400);
        }

        if ($this->isTruthy($payload['refunded'] ?? false)) {
            return response()->json(['status' => 'received']);
        }

        $providerStatus = strtoupper((string) ($payload['status'] ?? 'PENDING'));
        if ($providerStatus === 'SUCCESS') {
            [$statusResponse, $statusData] = $this->fetchStatus($c, $reference);
            $verifiedStatus = strtoupper((string) ($statusData['status'] ?? $statusData['orderStatus'] ?? 'PENDING'));
            if (!$statusResponse->successful() || ($statusResponse->json('code') ?? '') !== '00000' || $verifiedStatus !== 'SUCCESS') {
                // OPay retries non-2xx callbacks, so do not acknowledge success
                // until the independent status endpoint confirms it.
                return response()->json(['status' => 'verification_pending'], 503);
            }
            if (!$this->statusAmountMatches($statusData, $pending)) {
                Log::warning('OPay callback status verification amount/currency mismatch', ['reference' => $reference]);
                return response()->json(['status' => 'amount_or_currency_mismatch'], 400);
            }
        }

        $status = $providerStatus === 'SUCCESS'
            ? 'success'
            : (in_array($providerStatus, ['FAIL', 'CLOSE'], true) ? 'failed' : 'pending');
        Cache::put('opay_' . $reference, [
            'status' => $status,
            'transaction_id' => $payload['transactionId'] ?? null,
        ], now()->addMinutes(30));
        if ($status !== 'pending') {
            Cache::forget('opay_pending_' . $reference);
        }
        return response()->json(['status' => 'received']);
    }

    private function fetchStatus(array $credentials, string $reference): array
    {
        $body = [
            'country' => strtoupper($credentials['Country'] ?? 'NG'),
            'reference' => $reference,
        ];
        $response = Http::timeout(20)
            ->withHeaders($this->signedHeaders($credentials, $body))
            ->post($this->baseUrl($credentials) . '/api/v1/international/cashier/status', $body);

        return [$response, $response->json('data') ?: []];
    }

    private function statusAmountMatches(array $statusData, ?array $pending): bool
    {
        if (!$pending) {
            return false;
        }

        $amount = data_get($statusData, 'amount.total');
        $currency = strtoupper((string) data_get($statusData, 'amount.currency', ''));

        return $amount !== null
            && (int) $amount === (int) ($pending['amount'] ?? -1)
            && $currency !== ''
            && $currency === strtoupper((string) ($pending['currency'] ?? ''));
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
}

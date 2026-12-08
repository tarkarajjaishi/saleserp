<?php

namespace App\Services\Payment;

use App\Models\ExternalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymobOmanService implements PaymentGatewayInterface
{
    private const BASE_URL = 'https://oman.paymob.com';

    private function credentials(): array
    {
        $service = ExternalService::where('name', 'Paymob Oman')->first();
        abort_unless($service, 500, 'Paymob Oman gateway not configured.');
        $parts = explode(';', (string) $service->details, 2);
        $keys = array_map('trim', explode(',', $parts[0] ?? ''));
        $vals = array_map('trim', explode(',', $parts[1] ?? ''));
        $vals = array_pad($vals, count($keys), '');
        return array_combine($keys, array_slice($vals, 0, count($keys))) ?: [];
    }

    private function currency(): string
    {
        $currencyId = DB::table('general_settings')->value('currency') ?: 1;
        return strtoupper((string) (DB::table('currencies')->where('id', $currencyId)->value('code') ?: 'OMR'));
    }

    public function push(Request $request): JsonResponse
    {
        $request->validate(['amount' => 'required|numeric|min:0.001', 'order_id' => 'nullable|string|max:120']);
        $c = $this->credentials();
        foreach (['Secret_Key', 'Public_Key', 'Integration_IDs', 'HMAC_Secret'] as $key) {
            if (empty($c[$key])) return response()->json(['success' => false, 'message' => "Paymob Oman credential missing: {$key}."], 422);
        }
        $currency = $this->currency();
        if ($currency !== 'OMR') return response()->json(['success' => false, 'message' => 'Paymob Oman must be used with OMR transaction currency.'], 422);

        $reference = $request->order_id ?: ('SPO-' . now()->format('YmdHisv'));
        $amountMinor = (int) round(((float) $request->amount) * 1000); // OMR has 3 decimal places
        $integrationIds = array_values(array_filter(array_map('intval', preg_split('/[|,\s]+/', $c['Integration_IDs']))));
        if (!$integrationIds) return response()->json(['success' => false, 'message' => 'Paymob Oman Integration IDs are invalid.'], 422);

        $body = [
            'amount' => $amountMinor,
            'currency' => 'OMR',
            'payment_methods' => $integrationIds,
            'items' => [['name' => app_identity() . ' Payment', 'amount' => $amountMinor, 'description' => app_identity() . ' order ' . $reference, 'quantity' => 1]],
            'billing_data' => [
                'first_name' => 'Walk-in', 'last_name' => 'Customer', 'email' => 'customer@example.com',
                'phone_number' => '+96800000000', 'apartment' => 'NA', 'floor' => 'NA', 'street' => 'NA',
                'building' => 'NA', 'city' => 'Muscat', 'country' => 'OMN', 'state' => 'Muscat',
            ],
            'special_reference' => $reference,
            'expiration' => 1800,
            'notification_url' => route('payment.callback', ['gateway' => 'paymob-oman']),
            'redirection_url' => route('payment.success', ['gateway' => 'paymob-oman', 'order_id' => $reference]),
            'extras' => ['salepro_reference' => $reference],
        ];

        $response = Http::timeout(25)->withHeaders(['Authorization' => 'Token ' . $c['Secret_Key'], 'Accept' => 'application/json'])
            ->post(self::BASE_URL . '/v1/intention/', $body);
        $json = $response->json();
        if ($response->status() !== 201 || empty($json['client_secret'])) {
            Log::warning('Paymob Oman intention failed', ['status' => $response->status(), 'response' => $json]);
            return response()->json(['success' => false, 'message' => $json['detail'] ?? $json['message'] ?? 'Unable to create Paymob Oman intention.'], 422);
        }

        $orderId = (string) ($json['intention_order_id'] ?? '');
        Cache::put('paymob_oman_pending_' . $reference, ['amount_cents' => $amountMinor, 'currency' => 'OMR', 'order_id' => $orderId], now()->addMinutes(35));
        if ($orderId) Cache::put('paymob_oman_order_' . $orderId, $reference, now()->addMinutes(35));

        return response()->json([
            'success' => true,
            'order_id' => $reference,
            'provider_order_id' => $orderId,
            'intention_id' => $json['id'] ?? null,
            'qr_checkout_url' => self::BASE_URL . '/unifiedcheckout/?publicKey=' . urlencode($c['Public_Key']) . '&clientSecret=' . urlencode($json['client_secret']),
        ]);
    }

    public function queryStatus(Request $request): JsonResponse
    {
        $request->validate(['reference_id' => 'required|string']);
        if ($cached = Cache::get('paymob_oman_' . $request->reference_id)) return response()->json($cached);
        return response()->json(['status' => Cache::has('paymob_oman_pending_' . $request->reference_id) ? 'pending' : 'failed']);
    }

    private function hmacString(array $o): string
    {
        $v = fn($key, $default = '') => match ($key) {
            'order.id' => data_get($o, 'order.id', $default),
            'source_data.pan' => data_get($o, 'source_data.pan', $default),
            'source_data.sub_type' => data_get($o, 'source_data.sub_type', $default),
            'source_data.type' => data_get($o, 'source_data.type', $default),
            default => $o[$key] ?? $default,
        };
        $keys = ['amount_cents','created_at','currency','error_occured','has_parent_transaction','id','integration_id','is_3d_secure','is_auth','is_capture','is_refunded','is_standalone_payment','is_voided','order.id','owner','pending','source_data.pan','source_data.sub_type','source_data.type','success'];
        return implode('', array_map(fn($k) => is_bool($v($k)) ? ($v($k) ? 'true' : 'false') : (string) $v($k), $keys));
    }

    public function callback(Request $request): JsonResponse
    {
        $c = $this->credentials();
        $object = $request->input('obj', []);
        $received = (string) ($request->query('hmac') ?: $request->input('hmac', ''));
        if (!$object || !$received) return response()->json(['status' => 'invalid_callback'], 400);
        $expected = hash_hmac('sha512', $this->hmacString($object), $c['HMAC_Secret']);
        if (!hash_equals(strtolower($expected), strtolower($received))) {
            Log::warning('Paymob Oman callback HMAC mismatch');
            return response()->json(['status' => 'signature_mismatch'], 400);
        }

        $orderId = (string) data_get($object, 'order.id', '');
        $reference = $orderId ? Cache::get('paymob_oman_order_' . $orderId) : null;
        if (!$reference) $reference = (string) data_get($object, 'order.merchant_order_id', '');
        $pending = $reference ? Cache::get('paymob_oman_pending_' . $reference) : null;
        if (!$pending) return response()->json(['status' => 'unknown_order'], 400);
        if ((int) ($object['amount_cents'] ?? -1) !== (int) $pending['amount_cents'] || strtoupper((string) ($object['currency'] ?? '')) !== $pending['currency']) {
            return response()->json(['status' => 'amount_or_currency_mismatch'], 400);
        }

        $success = ($object['success'] ?? false) === true && ($object['pending'] ?? true) === false && ($object['error_occured'] ?? true) === false;
        $failed = ($object['pending'] ?? false) === false && !$success;
        $status = $success ? 'success' : ($failed ? 'failed' : 'pending');
        Cache::put('paymob_oman_' . $reference, ['status' => $status, 'transaction_id' => (string) ($object['id'] ?? '')], now()->addMinutes(30));
        if ($status !== 'pending') Cache::forget('paymob_oman_pending_' . $reference);
        return response()->json(['status' => 'received']);
    }
}

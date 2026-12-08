<?php

namespace App\Services\Payment;

use App\Models\ExternalService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Entities\EcommercePaymentAttempt;
use Modules\Ecommerce\Services\StorefrontPaymentService;
use Modules\Ecommerce\Services\Payments\ProviderCreationException;

class MpesaService implements PaymentGatewayInterface
{
    private function getCredentials(): array
    {
        $service = ExternalService::where('name', 'Mpesa')->first();
        if (!$service) {
            abort(500, 'M-Pesa gateway not configured.');
        }
        $lines = explode(';', $service->details);
        $keys  = explode(',', $lines[0]);
        $vals  = explode(',', $lines[1] ?? '');
        return array_combine($keys, array_slice(array_pad($vals, count($keys), ''), 0, count($keys)));
    }

    private function getAccessToken(array $creds): string
    {
        $consumerKey    = trim($creds['consumer_Key']    ?? '');
        $consumerSecret = trim($creds['consumer_Secret'] ?? '');
        $mode           = trim($creds['Mode']            ?? 'sandbox');

        $cacheKey    = 'mpesa_access_token_' . hash('sha256', (string) config('app.url') . '|' . $consumerKey . '|' . $consumerSecret . '|' . $mode);
        $cachedToken = Cache::get($cacheKey);
        if ($cachedToken) {
            return $cachedToken;
        }

        $baseUrl = $mode === 'live'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';

        try {
            $response = Http::withBasicAuth($consumerKey, $consumerSecret)
                ->acceptJson()->timeout(30)
                ->get($baseUrl . '/oauth/v1/generate', ['grant_type' => 'client_credentials']);
            $httpCode = $response->status();
            $data = $response->json() ?: [];
            $transportError = null;
        } catch (\Throwable $exception) {
            $httpCode = 0;
            $data = [];
            $transportError = $exception->getMessage();
        }

        Log::info('M-Pesa OAuth Response', [
            'http_code'  => $httpCode,
            'transport_error' => $transportError,
            'mode'       => $mode,
        ]);

        $token = $data['access_token'] ?? '';

        if ($token) {
            Cache::put($cacheKey, $token, 3300); // 55 মিনিট ক্যাশে রাখো
        }

        return $token;
    }

    private function formatPhone(string $phone): string
    {
        // Remove all non-numeric characters (+, spaces, dashes)
        $phone = preg_replace('/[^0-9]/', '', trim($phone));
        
        // Remove leading double zeros (e.g. 00254 -> 254)
        $phone = preg_replace('/^00/', '', $phone);

        // If it starts with '0' (e.g. 07XXXXXXXX), remove the '0'
        if (strpos($phone, '0') === 0) {
            $phone = substr($phone, 1);
        }

        // If it starts with '254', remove the '254' to isolate the main 9 digits
        if (strpos($phone, '254') === 0) {
            $phone = substr($phone, 3);
            
            // Just in case someone typed '25407XXXXXXXX', remove the extra '0'
            if (strpos($phone, '0') === 0) {
                $phone = substr($phone, 1);
            }
        }

        // Now we should be left with exactly 9 digits (e.g. 7XXXXXXXX or 1XXXXXXXX)
        // Prepend the required '254'
        return '254' . $phone;
    }

    public function push(Request $request): JsonResponse
    {
        $request->validate([
            'phone'  => 'required|string',
            'checkout' => 'required|array',
        ]);

        // Browser amount is never a payment authority. Quote the complete cart
        // with SalePro's server-side pricing contract before any M-Pesa request.
        try {
            $checkout = app(MpesaCheckoutIntegrity::class)->snapshot($request->input('checkout'), $request->user());
        } catch (\App\Exceptions\SaleValidationException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        $creds = $this->getCredentials();

        $required = ['consumer_Key', 'consumer_Secret', 'shortcode', 'passkey'];
        if (!in_array($creds['Mode'] ?? '', ['sandbox', 'live'], true)
            || !in_array($creds['TransactionType'] ?? '', ['CustomerPayBillOnline', 'CustomerBuyGoodsOnline'], true)
            || (($creds['TransactionType'] ?? '') === 'CustomerBuyGoodsOnline' && empty(trim($creds['TillNumber'] ?? '')))) {
            return response()->json(['success' => false, 'message' => 'Invalid or incomplete M-Pesa environment, transaction type or Till Number.'], 422);
        }
        foreach ($required as $field) {
            if (empty(trim($creds[$field] ?? ''))) {
                return response()->json([
                    'success' => false,
                    'message' => "M-Pesa credential missing: [{$field}]. Please configure it in Settings → Payment Gateways → Mpesa.",
                ], 422);
            }
        }

        $mode      = trim($creds['Mode']      ?? 'sandbox');
        $shortcode = trim($creds['shortcode'] ?? '');
        $passkey   = trim($creds['passkey']   ?? '');
        $baseUrl   = $mode === 'live' ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke';
        $token     = $this->getAccessToken($creds);

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'M-Pesa Authentication failed. Please check your Consumer Key/Secret.',
            ], 500);
        }

        $phone = $this->formatPhone($request->phone);
        if (!preg_match('/^254[17][0-9]{8}$/', $phone)) {
            return response()->json(['success' => false, 'message' => 'Enter a valid Kenyan M-Pesa mobile number.'], 422);
        }

        $timestamp   = now()->format('YmdHis');
        $password    = base64_encode($shortcode . $passkey . $timestamp);
        $amount      = $checkout['amount'];
        $callbackUrl = route('payment.callback', ['gateway' => 'mpesa']);
        // Safaricom must be able to reach the configured HTTPS callback endpoint.
        if (!str_starts_with($callbackUrl, 'https://')) {
            return response()->json(['success' => false, 'message' => 'M-Pesa requires a public HTTPS callback URL.'], 422);
        }

        // Reserve this exact cashier/cart/phone combination before asking
        // Safaricom to debit the customer. The unique key makes simultaneous
        // browser submissions converge on one durable local attempt.
        $initiationKey = hash('sha256', implode('|', [
            (string) $request->user()->id, $checkout['fingerprint'], $phone,
        ]));
        $placeholder = 'LOCAL-' . $initiationKey;
        $inserted = DB::table('mpesa_payment_attempts')->insertOrIgnore([
            'initiation_key' => $initiationKey,
            'checkout_request_id' => $placeholder,
            'user_id' => (int) $request->user()->id,
            'expected_amount' => $amount,
            'phone' => $phone,
            'currency' => 'KES',
            'status' => 'initiating',
            'checkout_fingerprint' => $checkout['fingerprint'],
            'customer_id' => $checkout['customer_id'],
            'warehouse_id' => $checkout['warehouse_id'],
            'currency_id' => $checkout['currency_id'],
            'checkout_expires_at' => now()->addHours(24),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $reservation = DB::table('mpesa_payment_attempts')->where('initiation_key', $initiationKey)->first();
        if (!$inserted && $reservation && $reservation->status === 'initiation_failed') {
            $inserted = DB::table('mpesa_payment_attempts')->where('id', $reservation->id)
                ->where('status', 'initiation_failed')->update([
                    'status' => 'initiating', 'result_desc' => null, 'updated_at' => now(),
                ]);
            $reservation = DB::table('mpesa_payment_attempts')->where('id', $reservation->id)->first();
        }
        if (!$inserted) {
            $hasProviderReference = $reservation && !str_starts_with((string) $reservation->checkout_request_id, 'LOCAL-');
            return response()->json([
                'success' => $hasProviderReference,
                'CheckoutRequestID' => $hasProviderReference ? $reservation->checkout_request_id : null,
                'message' => $hasProviderReference
                    ? 'Existing M-Pesa attempt found. Do not approve a second payment until this is reconciled.'
                    : 'An identical M-Pesa initiation is already in progress. Do not submit again.',
                'reused' => true,
            ], $hasProviderReference ? 200 : 409);
        }

        $payload = [
            'BusinessShortCode' => $shortcode,
            'Password'          => $password,
            'Timestamp'         => $timestamp,
            'TransactionType'   => $creds['TransactionType'],
            'Amount'            => $amount,
            'PartyA'            => $phone,
            'PartyB'            => $creds['TransactionType'] === 'CustomerBuyGoodsOnline' ? trim($creds['TillNumber']) : $shortcode,
            'PhoneNumber'       => $phone,
            'CallBackURL'       => $callbackUrl,
            'AccountReference'  => 'SP' . $checkout['customer_id'],
            'TransactionDesc'   => 'Payment',
        ];

        $ch = curl_init($baseUrl . '/mpesa/stkpush/v1/processrequest');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $result = json_decode($response, true);
        Log::info('M-Pesa STK Push Response', ['response' => $result, 'http_code' => $httpCode]);

        if (isset($result['ResponseCode']) && $result['ResponseCode'] === '0' && !empty($result['CheckoutRequestID'])) {
            $checkoutRequestId = (string) $result['CheckoutRequestID'];
            // Safaricom's STK callback does not carry a merchant HMAC. Bind any
            // later callback to a high-entropy CheckoutRequestID that this
            // SalePro instance actually initiated, rather than trusting an
            // arbitrary public callback payload.
            $bound = DB::table('mpesa_payment_attempts')
                ->where('id', $reservation->id)
                ->where('status', 'initiating')
                ->where('checkout_request_id', $placeholder)
                ->update([
                'checkout_request_id' => $checkoutRequestId,
                'merchant_request_id' => (string) ($result['MerchantRequestID'] ?? ''),
                'status' => 'pending',
                'updated_at' => now(),
            ]);
            if ($bound !== 1) {
                Log::critical('M-Pesa accepted externally but local reservation could not be bound', [
                    'initiation_key' => $initiationKey,
                    'checkout_request_id' => $checkoutRequestId,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'M-Pesa initiation requires operator reconciliation. Do not retry or charge again.',
                ], 503);
            }

            return response()->json([
                'success'           => true,
                'CheckoutRequestID' => $checkoutRequestId,
                'message'           => 'STK Push has been sent. Please enter your PIN on your phone.',
            ]);
        }

        DB::table('mpesa_payment_attempts')->where('id', $reservation->id)
            ->where('status', 'initiating')->update([
                'status' => 'initiation_failed',
                'result_desc' => substr((string) ($result['errorMessage'] ?? $result['ResponseDescription'] ?? 'STK Push failed.'), 0, 255),
                'updated_at' => now(),
            ]);
        return response()->json([
            'success' => false,
            'message' => $result['errorMessage'] ?? $result['ResponseDescription'] ?? 'STK Push failed.',
            'raw'     => $result,
        ], 400);
    }

    /**
     * Initiate an STK request for an already-persisted ecommerce Sale/payment
     * attempt. The durable row is written before Daraja is contacted.
     */
    public function initiateEcommerce(EcommercePaymentAttempt $attempt): array
    {
        if ($attempt->provider !== 'mpesa' || strtoupper((string) $attempt->currency_code) !== 'KES') {
            throw ValidationException::withMessages(['payment_mode' => __('db.M-Pesa ecommerce requires KES')]);
        }
        if (bccomp((string) $attempt->provider_amount, '1', 2) < 0
            || bccomp((string) $attempt->provider_amount, bcadd((string) $attempt->provider_amount, '0', 0), 2) !== 0) {
            throw ValidationException::withMessages(['amount' => __('db.M-Pesa requires a whole KES amount')]);
        }

        $sale = $attempt->sale()->firstOrFail();
        $phone = $this->formatPhone((string) $sale->billing_phone);
        if (!preg_match('/^254[17][0-9]{8}$/', $phone)) {
            throw ValidationException::withMessages(['billing_phone' => __('db.Enter a valid Kenyan M-Pesa mobile number')]);
        }

        $creds = $this->getCredentials();
        $this->assertCredentials($creds);
        $token = $this->getAccessToken($creds);
        if (!$token) {
            throw new ProviderCreationException(__('db.M-Pesa authentication failed'), false);
        }

        $callbackUrl = route('payment.callback', ['gateway' => 'mpesa']);
        if (!str_starts_with($callbackUrl, 'https://')) {
            throw ValidationException::withMessages([
                'payment_mode' => __('db.M-Pesa requires a public HTTPS callback URL'),
            ]);
        }

        $initiationKey = hash('sha256', 'ecommerce|' . $attempt->public_id);
        $placeholder = 'LOCAL-' . $initiationKey;
        $inserted = DB::table('mpesa_payment_attempts')->insertOrIgnore([
            'initiation_key' => $initiationKey,
            'checkout_request_id' => $placeholder,
            'user_id' => $sale->user_id,
            'expected_amount' => $attempt->provider_amount,
            'phone' => $phone,
            'currency' => 'KES',
            'status' => 'initiating',
            'checkout_fingerprint' => hash('sha256', 'ecommerce|' . $attempt->public_id . '|' . $sale->id),
            'customer_id' => $sale->customer_id,
            'warehouse_id' => $sale->warehouse_id,
            'currency_id' => $attempt->currency_id,
            'ecommerce_payment_attempt_id' => $attempt->id,
            'checkout_expires_at' => now()->addMinutes(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $reservation = DB::table('mpesa_payment_attempts')->where('initiation_key', $initiationKey)->first();
        if (!$inserted || !$reservation) {
            $existingReference = $reservation && !str_starts_with((string) $reservation->checkout_request_id, 'LOCAL-')
                ? (string) $reservation->checkout_request_id
                : null;
            if ($existingReference) {
                return $this->ecommerceSetup($attempt, $existingReference, true);
            }
            throw new ProviderCreationException(
                __('db.An identical M-Pesa initiation is already reserved; do not approve another payment'),
                true
            );
        }

        $timestamp = now()->format('YmdHis');
        $shortcode = trim((string) $creds['shortcode']);
        $payload = [
            'BusinessShortCode' => $shortcode,
            'Password' => base64_encode($shortcode . trim((string) $creds['passkey']) . $timestamp),
            'Timestamp' => $timestamp,
            'TransactionType' => $creds['TransactionType'],
            'Amount' => (int) $attempt->provider_amount,
            'PartyA' => $phone,
            'PartyB' => $creds['TransactionType'] === 'CustomerBuyGoodsOnline'
                ? trim((string) $creds['TillNumber']) : $shortcode,
            'PhoneNumber' => $phone,
            'CallBackURL' => $callbackUrl,
            'AccountReference' => substr('ECOM' . str_replace('-', '', $attempt->public_id), 0, 20),
            'TransactionDesc' => app_identity() . ' ecommerce payment',
        ];

        $baseUrl = ($creds['Mode'] ?? '') === 'live'
            ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke';
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(30)
                ->post($baseUrl . '/mpesa/stkpush/v1/processrequest', $payload);
            $result = $response->json() ?: [];
        } catch (\Throwable $exception) {
            throw new ProviderCreationException(
                __('db.M-Pesa creation outcome is unknown; reconcile the reserved attempt before retrying'),
                true,
                $exception
            );
        }

        if ($response->successful() && (string) ($result['ResponseCode'] ?? '') === '0'
            && !empty($result['CheckoutRequestID'])) {
            $checkoutId = (string) $result['CheckoutRequestID'];
            $bound = DB::table('mpesa_payment_attempts')->where('id', $reservation->id)
                ->where('status', 'initiating')->where('checkout_request_id', $placeholder)
                ->update([
                    'checkout_request_id' => $checkoutId,
                    'merchant_request_id' => (string) ($result['MerchantRequestID'] ?? ''),
                    'status' => 'pending',
                    'updated_at' => now(),
                ]);
            if ($bound !== 1) {
                throw new ProviderCreationException(
                    __('db.M-Pesa accepted the request but local binding requires reconciliation; do not retry'),
                    true
                );
            }
            return $this->ecommerceSetup($attempt, $checkoutId);
        }

        $message = (string) ($result['errorMessage'] ?? $result['ResponseDescription'] ?? __('db.M-Pesa STK request failed'));
        $uncertain = $response->serverError() || $response->status() === 429;
        if (!$uncertain) {
            DB::table('mpesa_payment_attempts')->where('id', $reservation->id)
                ->where('status', 'initiating')->update([
                    'status' => 'initiation_failed',
                    'result_desc' => substr($message, 0, 255),
                    'updated_at' => now(),
                ]);
        }
        throw new ProviderCreationException($message, $uncertain);
    }

    private function ecommerceSetup(EcommercePaymentAttempt $attempt, string $checkoutId, bool $reused = false): array
    {
        return [
            'provider_reference' => $checkoutId,
            'CheckoutRequestID' => $checkoutId,
            'status_url' => route('ecommerce.payment.status', [
                'provider' => 'mpesa', 'attempt' => $attempt->public_id,
            ]),
            'message' => __('db.STK Push sent; approve it once and wait for confirmation'),
            'reused' => $reused,
        ];
    }

    private function assertCredentials(array $creds): void
    {
        if (!in_array($creds['Mode'] ?? '', ['sandbox', 'live'], true)
            || !in_array($creds['TransactionType'] ?? '', ['CustomerPayBillOnline', 'CustomerBuyGoodsOnline'], true)
            || (($creds['TransactionType'] ?? '') === 'CustomerBuyGoodsOnline' && empty(trim($creds['TillNumber'] ?? '')))) {
            throw ValidationException::withMessages(['payment_mode' => __('db.Invalid M-Pesa configuration')]);
        }
        foreach (['consumer_Key', 'consumer_Secret', 'shortcode', 'passkey'] as $field) {
            if (empty(trim($creds[$field] ?? ''))) {
                throw ValidationException::withMessages(['payment_mode' => __('db.M-Pesa credentials are incomplete')]);
            }
        }
    }

    /**
     * Safaricom Dynamic QR Code generate করো
     * কাস্টমার M-Pesa App দিয়ে স্ক্যান করে সরাসরি পেমেন্ট করতে পারবে
     */
    public function generateDynamicQr(Request $request): JsonResponse
    {
        // QR payments require their own authoritative settlement and order linkage.
        return response()->json(['success' => false, 'message' => 'M-Pesa QR payments are not enabled.'], 422);
    }

    public function queryStatus(Request $request): JsonResponse
    {
        $request->validate(['reference_id' => 'required|string|max:191']);
        $attempt = DB::table('mpesa_payment_attempts')
            ->where('checkout_request_id', $request->reference_id)->first();
        if (!$attempt || (!$request->user() || (int) $attempt->user_id !== (int) $request->user()->id)) {
            return response()->json(['message' => 'Payment attempt not found.'], 404);
        }
        return response()->json([
            'status' => $attempt->status === 'confirmed' || $attempt->status === 'finalized' ? 'success' : $attempt->status,
            'message' => $attempt->result_desc,
        ]);
    }

    /**
     * Independent Daraja STK query. Never accept the public callback as the
     * authority for successful collection: Safaricom STK callbacks lack a
     * cryptographic signature and can be replayed by anyone knowing the ID.
     */
    private function verifyStkWithSafaricom(string $checkoutId): array
    {
        $creds = $this->getCredentials();
        $shortcode = trim((string) ($creds['shortcode'] ?? ''));
        $passkey = trim((string) ($creds['passkey'] ?? ''));
        $mode = trim((string) ($creds['Mode'] ?? ''));
        if (!$shortcode || !$passkey || !in_array($mode, ['sandbox', 'live'], true)) {
            return ['verified' => false, 'reason' => 'gateway_config'];
        }
        $token = $this->getAccessToken($creds);
        if (!$token) return ['verified' => false, 'reason' => 'oauth'];
        $timestamp = now()->format('YmdHis');
        $payload = [
            'BusinessShortCode' => $shortcode,
            'Password' => base64_encode($shortcode . $passkey . $timestamp),
            'Timestamp' => $timestamp,
            'CheckoutRequestID' => $checkoutId,
        ];
        $baseUrl = $mode === 'live' ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke';
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(15)
                ->post($baseUrl . '/mpesa/stkpushquery/v1/query', $payload);
            $httpCode = $response->status();
            $data = $response->json();
        } catch (\Throwable $exception) {
            return ['verified' => false, 'reason' => 'query_unavailable'];
        }
        if ($httpCode !== 200 || !is_array($data)
            || (string) ($data['CheckoutRequestID'] ?? '') !== $checkoutId
            || (string) ($data['ResponseCode'] ?? '') !== '0') {
            return ['verified' => false, 'reason' => 'query_unavailable'];
        }
        return [
            'verified' => array_key_exists('ResultCode', $data),
            'result_code' => (string) ($data['ResultCode'] ?? ''),
            'reason' => 'query_result',
        ];
    }

    /**
     * Bounded operator/cron reconciliation. STK Query confirms only transaction
     * state, NOT receipt/amount/phone. Successful queries without valid callback
     * metadata are placed in needs_review, NEVER recorded as collected.
     */
    public function reconcilePending(string $checkoutId): string
    {
        $attempt = DB::table('mpesa_payment_attempts')->where('checkout_request_id', $checkoutId)->first();
        if (!$attempt || !in_array($attempt->status, ['pending', 'needs_review'], true)) {
            return 'skipped';
        }
        $query = $this->verifyStkWithSafaricom($checkoutId);
        return DB::transaction(function () use ($attempt, $query) {
            $locked = DB::table('mpesa_payment_attempts')->where('id', $attempt->id)->lockForUpdate()->first();
            if (!$locked || !in_array($locked->status, ['pending', 'needs_review'], true)) return 'skipped';
            $updates = [
                'query_attempts' => min(65535, (int) $locked->query_attempts + 1),
                'last_queried_at' => now(),
                'updated_at' => now(),
            ];
            if ($query['verified']) {
                $updates['provider_result_code'] = $query['result_code'];
                if ($query['result_code'] === '0') {
                    $updates['status'] = 'needs_review';
                    $updates['result_desc'] = 'Safaricom reports success; original callback receipt/amount/phone evidence missing. Manual reconciliation required.';
                } else {
                    $updates['status'] = $query['result_code'] === '1032' ? 'cancelled' : 'failed';
                    $updates['result_code'] = $query['result_code'];
                    $updates['result_desc'] = 'Safaricom STK query reported non-success.';
                }
            }
            DB::table('mpesa_payment_attempts')->where('id', $locked->id)->update($updates);
            return !$query['verified'] ? 'unavailable' : $updates['status'];
        });
    }

    public function callback(Request $request): JsonResponse
    {
        $body = $request->input('Body.stkCallback');
        $checkoutId = is_array($body) ? ($body['CheckoutRequestID'] ?? null) : null;
        if (!is_string($checkoutId) || strlen($checkoutId) > 191 || !$checkoutId) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Unknown checkout request'], 400);
        }
        $resultCode = (string) ($body['ResultCode'] ?? '');
        if (!preg_match('/^[0-9]{1,9}$/', $resultCode)) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid result code'], 400);
        }
        $items = $body['CallbackMetadata']['Item'] ?? [];
        $metadata = collect(is_array($items) ? $items : [])->filter(fn ($item) => is_array($item))
            ->mapWithKeys(fn ($item) => isset($item['Name']) ? [$item['Name'] => $item['Value'] ?? null] : []);

        // Never make upstream requests for arbitrary attacker-supplied IDs.
        if (!DB::table('mpesa_payment_attempts')->where('checkout_request_id', $checkoutId)->exists()) {
            // Safaricom can deliver the callback before the STK initiation HTTP
            // response is bound locally. Preserve the first payload durably so
            // the scheduled reconciler can replay it once the attempt exists.
            DB::table('mpesa_callback_inbox')->insertOrIgnore([
                'checkout_request_id' => $checkoutId,
                'payload' => json_encode(['Body' => ['stkCallback' => $body]], JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Deferred for verified replay'], 202);
        }
        // Query independently before taking the database lock. An unverified
        // callback must not mark money received OR irreversibly fail an attempt.
        $query = $this->verifyStkWithSafaricom($checkoutId);
        if (!$query['verified'] || $query['result_code'] !== $resultCode) {
            Log::warning('M-Pesa callback not corroborated by Safaricom STK query', [
                'checkout_id' => $checkoutId, 'reason' => $query['reason'],
            ]);
            // Non-2xx encourages Safaricom to retry while query is temporarily
            // unavailable. An operator must reconcile long-lived pending attempts.
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Provider verification pending'], 503);
        }
        $accepted = DB::transaction(function () use ($checkoutId, $body, $resultCode, $metadata) {
            $attempt = DB::table('mpesa_payment_attempts')->where('checkout_request_id', $checkoutId)
                ->lockForUpdate()->first();
            if (!$attempt) return false;
            if (in_array($attempt->status, ['confirmed', 'finalized', 'refunded', 'failed', 'cancelled'], true)) {
                return true; // Idempotent; never demote confirmed payment.
            }
            $status = $resultCode === '0' ? 'confirmed' : ($resultCode === '1032' ? 'cancelled' : 'failed');
            $receipt = null;
            if ($status === 'confirmed') {
                $amount = $metadata->get('Amount');
                $phone = $metadata->get('PhoneNumber');
                $receipt = $metadata->get('MpesaReceiptNumber');
                if (!is_numeric($amount) || bccomp((string) $amount, (string) $attempt->expected_amount, 2) !== 0
                    || (string) $phone !== (string) $attempt->phone
                    || !is_string($receipt) || !preg_match('/^[A-Za-z0-9]{5,60}$/', $receipt)) {
                    Log::warning('M-Pesa callback failed evidence verification', ['checkout_id' => $checkoutId]);
                    return false;
                }
            }
            DB::table('mpesa_payment_attempts')->where('id', $attempt->id)->update([
                'status' => $status,
                'result_code' => $resultCode,
                'result_desc' => substr((string) ($body['ResultDesc'] ?? ''), 0, 255),
                'receipt_number' => $receipt,
                'confirmed_at' => $status === 'confirmed' ? now() : null,
                'updated_at' => now(),
            ]);
            return true;
        });
        if ($accepted) {
            DB::table('mpesa_callback_inbox')->where('checkout_request_id', $checkoutId)
                ->whereNull('processed_at')->update(['processed_at' => now(), 'updated_at' => now()]);
            try {
                $this->syncEcommerceResult($checkoutId);
            } catch (\Throwable $exception) {
                Log::critical('Confirmed M-Pesa ecommerce funds require recovery', [
                    'checkout_request_id' => $checkoutId,
                    'error' => $exception->getMessage(),
                ]);
                DB::table('mpesa_payment_attempts')->where('checkout_request_id', $checkoutId)
                    ->where('status', 'confirmed')->update([
                        'resolution_state' => 'needs_action',
                        'resolution_note' => substr('Ecommerce finalization failed: ' . $exception->getMessage(), 0, 1000),
                        'updated_at' => now(),
                    ]);
                return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Local finalization pending'], 503);
            }
            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }
        return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Unknown or mismatched payment'], 400);
    }

    /**
     * Apply a confirmed ecommerce collection through the common exactly-once
     * sale/payment/accounting transaction. Safe to invoke repeatedly.
     */
    public function finalizeConfirmedEcommerce(string $checkoutId): string
    {
        $mpesa = DB::table('mpesa_payment_attempts')->where('checkout_request_id', $checkoutId)->first();
        if (!$mpesa || !$mpesa->ecommerce_payment_attempt_id) {
            return 'not_ecommerce';
        }
        if ($mpesa->status === 'finalized') {
            return 'finalized';
        }
        if ($mpesa->status !== 'confirmed' || !$mpesa->receipt_number) {
            return 'not_confirmed';
        }

        $attempt = EcommercePaymentAttempt::findOrFail($mpesa->ecommerce_payment_attempt_id);
        if (!$attempt->provider_reference
            && in_array($attempt->creation_state, [
                StorefrontPaymentService::CREATION_CREATING,
                StorefrontPaymentService::CREATION_RECOVERY,
            ], true)) {
            $attempt = app(StorefrontPaymentService::class)->recoverMpesaProviderCreation(
                $attempt->public_id,
                $checkoutId
            );
        }
        if ($attempt->provider !== 'mpesa'
            || !hash_equals((string) $attempt->provider_reference, $checkoutId)
            || strtoupper((string) $attempt->currency_code) !== 'KES') {
            throw ValidationException::withMessages(['payment' => __('db.M-Pesa ecommerce linkage is invalid')]);
        }

        $completed = app(StorefrontPaymentService::class)->completeVerified(
            $attempt->public_id,
            (string) $mpesa->receipt_number,
            (string) $mpesa->expected_amount,
            'KES',
            [
                'verified' => true,
                'provider' => 'mpesa',
                'verification' => 'daraja_callback_plus_stk_query',
                'checkout_request_id' => $checkoutId,
                'receipt_number' => (string) $mpesa->receipt_number,
                'phone' => (string) $mpesa->phone,
            ]
        );

        DB::transaction(function () use ($mpesa, $completed) {
            $locked = DB::table('mpesa_payment_attempts')->where('id', $mpesa->id)->lockForUpdate()->first();
            if ($locked && $locked->status === 'confirmed') {
                DB::table('mpesa_payment_attempts')->where('id', $locked->id)->update([
                    'status' => 'finalized',
                    'sale_id' => $completed->sale_id,
                    'payment_id' => $completed->payment_id,
                    'finalized_at' => now(),
                    'resolution_state' => 'auto_finalized',
                    'resolution_note' => null,
                    'resolved_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }, 3);

        return 'finalized';
    }

    private function syncEcommerceResult(string $checkoutId): string
    {
        $mpesa = DB::table('mpesa_payment_attempts')->where('checkout_request_id', $checkoutId)->first();
        if (!$mpesa || !$mpesa->ecommerce_payment_attempt_id) {
            return 'not_ecommerce';
        }
        if ($mpesa->status === 'confirmed' || $mpesa->status === 'finalized') {
            return $this->finalizeConfirmedEcommerce($checkoutId);
        }
        if (in_array($mpesa->status, ['failed', 'cancelled'], true)) {
            $attempt = EcommercePaymentAttempt::findOrFail($mpesa->ecommerce_payment_attempt_id);
            app(StorefrontPaymentService::class)->fail(
                $attempt->public_id,
                'Daraja result ' . ($mpesa->result_code ?: 'unknown') . ': ' . ($mpesa->result_desc ?: $mpesa->status)
            );
            return $mpesa->status;
        }
        return 'pending';
    }
}

<?php

namespace App\Services\Payment;

use App\Models\PosPaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Hosted checkout and terminal push adapters not covered by legacy POS services. */
final class PosHostedGatewayProvider
{
    public function start(string $gateway, PosPaymentAttempt $attempt, array $c, Request $request): array
    {
        return match ($gateway) {
            'paypal' => $this->startPayPal($attempt, $c),
            'paystack' => $this->startPaystack($attempt, $c, $request),
            'mollie' => $this->startMollie($attempt, $c),
            'xendit' => $this->startXendit($attempt, $c),
            'pesapal' => $this->startPesapal($attempt, $c, $request),
            'moneipoint' => $this->startMoniepoint($attempt, $c),
            'bkash' => $this->startBkash($attempt, $c),
            'sslcommerz' => $this->startSslcommerz($attempt, $c, $request),
            'paydunya' => $this->startPaydunya($attempt, $c),
            default => throw new \InvalidArgumentException('Unsupported POS gateway.'),
        };
    }

    public function status(string $gateway, PosPaymentAttempt $attempt, array $c): array
    {
        return match ($gateway) {
            'paypal' => $this->payPalStatus($attempt, $c),
            'paystack' => $this->paystackStatus($attempt, $c),
            'mollie' => $this->mollieStatus($attempt, $c),
            'xendit' => $this->xenditStatus($attempt, $c),
            'pesapal' => $this->pesapalStatus($attempt, $c),
            'moneipoint' => $this->moniepointStatus($attempt, $c),
            'bkash' => $this->bkashStatus($attempt, $c),
            'sslcommerz' => $this->sslcommerzStatus($attempt, $c),
            'paydunya' => $this->paydunyaStatus($attempt, $c),
            default => throw new \InvalidArgumentException('Unsupported POS gateway.'),
        };
    }

    private function required(array $c, string $key): string
    {
        $value = trim((string) ($c[$key] ?? ''));
        if ($value === '' || str_contains(strtolower($value), 'your_')) {
            throw new \RuntimeException("Missing {$key} gateway credential.");
        }
        return $value;
    }

    private function response($response, string $gateway): array
    {
        if (!$response->successful() || !is_array($response->json())) {
            throw new \RuntimeException("{$gateway} provider request failed (HTTP {$response->status()}).");
        }
        return $response->json();
    }

    private function payPalBase(array $c): string
    {
        return strtolower($c['Mode'] ?? 'sandbox') === 'live'
            ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    private function payPalToken(array $c): string
    {
        $response = Http::timeout(20)->withBasicAuth($this->required($c, 'Client ID'), $this->required($c, 'Client Secret'))
            ->asForm()->post($this->payPalBase($c) . '/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        return $this->response($response, 'PayPal')['access_token'] ?? throw new \RuntimeException('PayPal access token missing.');
    }

    private function startPayPal(PosPaymentAttempt $a, array $c): array
    {
        $zeroDecimal = in_array($a->currency, ['HUF', 'JPY', 'TWD'], true);
        if ($zeroDecimal && bccomp((string) $a->expected_amount, (string) (int) $a->expected_amount, 4) !== 0) {
            throw new \RuntimeException('PayPal requires a whole amount for this currency.');
        }
        $data = $this->response(Http::timeout(25)->withToken($this->payPalToken($c))
            ->withHeaders(['PayPal-Request-Id' => $a->attempt_uuid])->post($this->payPalBase($c) . '/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $a->attempt_uuid,
                    'amount' => ['currency_code' => $a->currency,
                        'value' => number_format((float) $a->expected_amount, $zeroDecimal ? 0 : 2, '.', '')],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'return_url' => route('payment.success'), 'cancel_url' => route('payment.failed'),
                    'user_action' => 'PAY_NOW',
                ]]],
            ]), 'PayPal');
        $url = collect($data['links'] ?? [])->firstWhere('rel', 'payer-action')['href']
            ?? collect($data['links'] ?? [])->firstWhere('rel', 'approve')['href'] ?? null;
        if (empty($data['id']) || !$url) throw new \RuntimeException('PayPal did not return an approval URL.');
        return ['order_id' => $data['id'], 'checkout_url' => $url];
    }

    private function payPalStatus(PosPaymentAttempt $a, array $c): array
    {
        $token = $this->payPalToken($c);
        $base = $this->payPalBase($c) . '/v2/checkout/orders/' . rawurlencode($a->order_id);
        $order = $this->response(Http::timeout(20)->withToken($token)->get($base), 'PayPal');
        if (data_get($order, 'purchase_units.0.reference_id') !== $a->attempt_uuid) {
            throw new \RuntimeException('PayPal order reference mismatch.');
        }
        if (($order['status'] ?? '') === 'APPROVED') {
            $order = $this->response(Http::timeout(25)->withToken($token)
                ->withHeaders(['PayPal-Request-Id' => substr($a->attempt_uuid, 0, 32) . '-cap'])
                ->post($base . '/capture', []), 'PayPal');
        }
        if (data_get($order, 'purchase_units.0.reference_id') !== $a->attempt_uuid) {
            throw new \RuntimeException('PayPal order reference mismatch.');
        }
        $capture = data_get($order, 'purchase_units.0.payments.captures.0', []);
        return [
            'status' => ($order['status'] ?? '') === 'COMPLETED' && ($capture['status'] ?? '') === 'COMPLETED'
                ? 'success' : (($order['status'] ?? '') === 'VOIDED' ? 'failed' : 'pending'),
            'amount' => data_get($capture, 'amount.value'),
            'currency' => data_get($capture, 'amount.currency_code'),
            'payment_id' => $capture['id'] ?? $a->order_id,
        ];
    }

    private function startPaystack(PosPaymentAttempt $a, array $c, Request $request): array
    {
        $email = $request->input('customer_email') ?: $request->user()->email;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('Paystack requires a customer email.');
        $data = $this->response(Http::timeout(25)->withToken($this->required($c, 'Secret_Key'))
            ->post('https://api.paystack.co/transaction/initialize', [
                'email' => $email, 'amount' => (int) round((float) $a->expected_amount * 100),
                'currency' => $a->currency, 'reference' => $a->attempt_uuid,
                'callback_url' => route('payment.success'),
            ]), 'Paystack');
        if (!($data['status'] ?? false) || empty($data['data']['authorization_url'])) {
            throw new \RuntimeException('Paystack did not create a checkout.');
        }
        return ['order_id' => $a->attempt_uuid, 'checkout_url' => $data['data']['authorization_url']];
    }

    private function paystackStatus(PosPaymentAttempt $a, array $c): array
    {
        $data = $this->response(Http::timeout(20)->withToken($this->required($c, 'Secret_Key'))
            ->get('https://api.paystack.co/transaction/verify/' . rawurlencode($a->order_id)), 'Paystack');
        $payment = $data['data'] ?? [];
        if (($payment['reference'] ?? '') !== $a->order_id) {
            throw new \RuntimeException('Paystack reference mismatch.');
        }
        return [
            'status' => ($payment['status'] ?? '') === 'success' ? 'success'
                : (in_array($payment['status'] ?? '', ['failed', 'abandoned', 'reversed'], true) ? 'failed' : 'pending'),
            'amount' => isset($payment['amount']) ? bcdiv((string) $payment['amount'], '100', 4) : null,
            'currency' => $payment['currency'] ?? null,
            'payment_id' => (string) ($payment['id'] ?? $a->order_id),
        ];
    }

    private function startMollie(PosPaymentAttempt $a, array $c): array
    {
        $data = $this->response(Http::timeout(25)->withToken($this->required($c, 'api_key'))
            ->post('https://api.mollie.com/v2/payments', [
                'amount' => ['currency' => $a->currency, 'value' => number_format((float) $a->expected_amount, 2, '.', '')],
                'description' => 'SalePro POS ' . $a->attempt_uuid,
                'redirectUrl' => route('payment.success'),
                'webhookUrl' => route('payment.callback', ['gateway' => 'mollie']),
                'metadata' => ['pos_attempt' => $a->attempt_uuid],
            ]), 'Mollie');
        if (empty($data['id']) || empty($data['_links']['checkout']['href'])) {
            throw new \RuntimeException('Mollie did not return a checkout URL.');
        }
        return ['order_id' => $data['id'], 'checkout_url' => $data['_links']['checkout']['href']];
    }

    private function mollieStatus(PosPaymentAttempt $a, array $c): array
    {
        $data = $this->response(Http::timeout(20)->withToken($this->required($c, 'api_key'))
            ->get('https://api.mollie.com/v2/payments/' . rawurlencode($a->order_id)), 'Mollie');
        if (($data['id'] ?? '') !== $a->order_id
            || data_get($data, 'metadata.pos_attempt') !== $a->attempt_uuid) {
            throw new \RuntimeException('Mollie payment reference mismatch.');
        }
        return [
            'status' => ($data['status'] ?? '') === 'paid' ? 'success'
                : (in_array($data['status'] ?? '', ['failed', 'expired', 'canceled'], true) ? 'failed' : 'pending'),
            'amount' => data_get($data, 'amount.value'),
            'currency' => data_get($data, 'amount.currency'),
            'payment_id' => $data['id'] ?? $a->order_id,
        ];
    }

    private function xenditKey(array $c): string
    {
        return $this->required($c, 'secret_key');
    }

    private function startXendit(PosPaymentAttempt $a, array $c): array
    {
        $country = ['IDR' => 'ID', 'PHP' => 'PH', 'VND' => 'VN', 'THB' => 'TH', 'SGD' => 'SG', 'MYR' => 'MY'][$a->currency] ?? null;
        if (!$country) throw new \RuntimeException('Xendit does not support this POS currency.');
        $data = $this->response(Http::timeout(25)->withBasicAuth($this->xenditKey($c), '')
            ->post('https://api.xendit.co/sessions', [
                'reference_id' => $a->attempt_uuid, 'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK',
                'amount' => (float) $a->expected_amount, 'currency' => $a->currency, 'country' => $country,
                'capture_method' => 'AUTOMATIC', 'description' => 'SalePro POS payment',
                'success_return_url' => route('payment.success'),
                'cancel_return_url' => route('payment.failed'),
            ]), 'Xendit');
        if (empty($data['payment_session_id']) || empty($data['payment_link_url'])) {
            throw new \RuntimeException('Xendit did not return a payment link.');
        }
        return ['order_id' => $data['payment_session_id'], 'checkout_url' => $data['payment_link_url']];
    }

    private function xenditStatus(PosPaymentAttempt $a, array $c): array
    {
        $data = $this->response(Http::timeout(20)->withBasicAuth($this->xenditKey($c), '')
            ->get('https://api.xendit.co/sessions/' . rawurlencode($a->order_id)), 'Xendit');
        if (($data['reference_id'] ?? '') !== $a->attempt_uuid) {
            throw new \RuntimeException('Xendit session reference mismatch.');
        }
        return [
            'status' => ($data['status'] ?? '') === 'COMPLETED' && !empty($data['payment_id']) ? 'success'
                : (in_array($data['status'] ?? '', ['EXPIRED', 'CANCELED'], true) ? 'failed' : 'pending'),
            'amount' => $data['amount'] ?? null, 'currency' => $data['currency'] ?? null,
            'payment_id' => $data['payment_id'] ?? $a->order_id,
        ];
    }

    private function pesapalBase(array $c): string
    {
        return strtolower($c['Mode'] ?? 'sandbox') === 'live'
            ? 'https://pay.pesapal.com/v3/api' : 'https://cybqa.pesapal.com/pesapalv3/api';
    }

    private function pesapalToken(array $c): string
    {
        $data = $this->response(Http::timeout(20)->post($this->pesapalBase($c) . '/Auth/RequestToken', [
            'consumer_key' => $this->required($c, 'Consumer Key'),
            'consumer_secret' => $this->required($c, 'Consumer Secret'),
        ]), 'Pesapal');
        return $data['token'] ?? throw new \RuntimeException('Pesapal token missing.');
    }

    private function startPesapal(PosPaymentAttempt $a, array $c, Request $request): array
    {
        $token = $this->pesapalToken($c);
        $base = $this->pesapalBase($c);
        $ipn = $this->response(Http::timeout(20)->withToken($token)->post($base . '/URLSetup/RegisterIPN', [
            'url' => route('payment.callback', ['gateway' => 'pesapal']),
            'ipn_notification_type' => 'POST',
        ]), 'Pesapal');
        if (empty($ipn['ipn_id'])) throw new \RuntimeException('Pesapal IPN registration failed.');
        $email = $request->input('customer_email') ?: $request->user()->email;
        $phone = $request->input('customer_phone');
        if (!$email && !$phone) throw new \RuntimeException('Pesapal requires a customer email or phone.');
        $data = $this->response(Http::timeout(25)->withToken($token)->post($base . '/Transactions/SubmitOrderRequest', [
            'id' => substr($a->attempt_uuid, 0, 50), 'currency' => $a->currency,
            'amount' => (float) $a->expected_amount, 'description' => 'SalePro POS payment',
            'callback_url' => route('payment.success'), 'cancellation_url' => route('payment.failed'),
            'notification_id' => $ipn['ipn_id'],
            'billing_address' => [
                'email_address' => $email, 'phone_number' => $phone,
                'first_name' => 'POS', 'last_name' => 'Customer',
            ],
        ]), 'Pesapal');
        if (empty($data['order_tracking_id']) || empty($data['redirect_url'])) {
            throw new \RuntimeException('Pesapal did not return a checkout link.');
        }
        return ['order_id' => $data['order_tracking_id'], 'checkout_url' => $data['redirect_url']];
    }

    private function pesapalStatus(PosPaymentAttempt $a, array $c): array
    {
        $data = $this->response(Http::timeout(20)->withToken($this->pesapalToken($c))
            ->get($this->pesapalBase($c) . '/Transactions/GetTransactionStatus', [
                'orderTrackingId' => $a->order_id,
            ]), 'Pesapal');
        if (($data['merchant_reference'] ?? '') !== substr($a->attempt_uuid, 0, 50)) {
            throw new \RuntimeException('Pesapal merchant reference mismatch.');
        }
        $state = strtoupper((string) ($data['payment_status_description'] ?? ''));
        return [
            'status' => $state === 'COMPLETED' && (int) ($data['status_code'] ?? 0) === 1 ? 'success'
                : (in_array($state, ['FAILED', 'INVALID', 'REVERSED'], true) ? 'failed' : 'pending'),
            'amount' => $data['amount'] ?? null, 'currency' => $data['currency'] ?? null,
            'payment_id' => $data['confirmation_code'] ?? $a->order_id,
        ];
    }

    private function moniepointToken(array $c): string
    {
        $data = $this->response(Http::timeout(20)->post($this->moniepointBase($c) . '/v1/auth', [
            'clientId' => $this->required($c, 'client_id'),
            'clientSecret' => $this->required($c, 'client_secret'),
        ]), 'Moniepoint');
        return $data['accessToken'] ?? throw new \RuntimeException('Moniepoint token missing.');
    }

    private function moniepointBase(array $c): string
    {
        return strtolower($c['Mode'] ?? 'sandbox') === 'live'
            ? 'https://channel.moniepoint.com'
            : 'https://moniepoint-pos-backend-service.development.moniepoint.com';
    }

    private function startMoniepoint(PosPaymentAttempt $a, array $c): array
    {
        if ($a->currency !== 'NGN') throw new \RuntimeException('Moniepoint terminal payments require NGN.');
        $data = $this->response(Http::timeout(25)->withToken($this->moniepointToken($c))
            ->post($this->moniepointBase($c) . '/v1/transactions', [
                'terminalSerial' => $this->required($c, 'terminal_serial'),
                'amount' => (int) round((float) $a->expected_amount * 100),
                'merchantReference' => $a->attempt_uuid,
                'transactionType' => 'PURCHASE',
                'paymentMethod' => 'CARD_PURCHASE',
            ]), 'Moniepoint');
        if (($data['merchantReference'] ?? '') !== $a->attempt_uuid) {
            throw new \RuntimeException('Moniepoint did not bind the terminal request.');
        }
        return ['order_id' => $a->attempt_uuid, 'message' => 'Complete payment on the Moniepoint terminal.'];
    }

    private function moniepointStatus(PosPaymentAttempt $a, array $c): array
    {
        $data = $this->response(Http::timeout(20)->withToken($this->moniepointToken($c))
            ->get($this->moniepointBase($c) . '/v1/transactions/merchants/' . rawurlencode($a->order_id)), 'Moniepoint');
        if (($data['merchantReference'] ?? '') !== $a->attempt_uuid) {
            throw new \RuntimeException('Moniepoint merchant reference mismatch.');
        }
        $state = strtoupper((string) ($data['processingStatus'] ?? $data['transactionStatus'] ?? ''));
        return [
            'status' => $state === 'PROCESSED' && strtoupper((string) ($data['responseMessage'] ?? '')) === 'APPROVED'
                ? 'success' : (in_array($state, ['FAILED', 'DECLINED', 'CANCELLED'], true) ? 'failed' : 'pending'),
            'amount' => isset($data['actualAmount']) ? bcdiv((string) $data['actualAmount'], '100', 4) : null,
            'currency' => 'NGN',
            'payment_id' => $data['transactionReference'] ?? $a->order_id,
        ];
    }

    private function bkashBase(array $c): string
    {
        return strtolower($c['Mode'] ?? 'sandbox') === 'live'
            ? 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout'
            : 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';
    }

    private function bkashHeaders(array $c): array
    {
        $base = $this->bkashBase($c);
        $data = $this->response(Http::timeout(20)->withHeaders([
            'username' => $this->required($c, 'username'),
            'password' => $this->required($c, 'password'),
        ])->post($base . '/token/grant', [
            'app_key' => $this->required($c, 'app_key'),
            'app_secret' => $this->required($c, 'app_secret'),
        ]), 'bKash');
        if (empty($data['id_token'])) throw new \RuntimeException('bKash token missing.');
        return ['Authorization' => $data['id_token'], 'X-APP-Key' => $c['app_key']];
    }

    private function startBkash(PosPaymentAttempt $a, array $c): array
    {
        if ($a->currency !== 'BDT') throw new \RuntimeException('bKash requires BDT.');
        $data = $this->response(Http::timeout(25)->withHeaders($this->bkashHeaders($c))
            ->post($this->bkashBase($c) . '/create', [
                'mode' => '0011', 'payerReference' => $a->attempt_uuid,
                'callbackURL' => route('payment.bkash.complete', ['attempt' => $a->attempt_uuid]),
                'amount' => (string) $a->expected_amount, 'currency' => 'BDT',
                'intent' => 'sale', 'merchantInvoiceNumber' => $a->attempt_uuid,
            ]), 'bKash');
        if (empty($data['paymentID']) || empty($data['bkashURL'])) {
            throw new \RuntimeException('bKash did not return a checkout URL.');
        }
        return ['order_id' => $data['paymentID'], 'checkout_url' => $data['bkashURL']];
    }

    public function completeBkash(PosPaymentAttempt $a, array $c): void
    {
        $this->response(Http::timeout(25)->withHeaders($this->bkashHeaders($c))
            ->post($this->bkashBase($c) . '/execute', ['paymentID' => $a->order_id]), 'bKash');
    }

    private function bkashStatus(PosPaymentAttempt $a, array $c): array
    {
        $data = $this->response(Http::timeout(20)->withHeaders($this->bkashHeaders($c))
            ->post($this->bkashBase($c) . '/payment/status', ['paymentID' => $a->order_id]), 'bKash');
        if (($data['paymentID'] ?? '') !== $a->order_id) {
            throw new \RuntimeException('bKash payment reference mismatch.');
        }
        return [
            'status' => strtoupper((string) ($data['transactionStatus'] ?? '')) === 'COMPLETED' ? 'success' : 'pending',
            'amount' => $data['amount'] ?? null, 'currency' => $data['currency'] ?? null,
            'payment_id' => $data['trxID'] ?? $a->order_id,
        ];
    }

    private function sslBase(array $c): string
    {
        return strtolower($c['Mode'] ?? 'sandbox') === 'live'
            ? 'https://securepay.sslcommerz.com' : 'https://sandbox.sslcommerz.com';
    }

    private function startSslcommerz(PosPaymentAttempt $a, array $c, Request $request): array
    {
        if ($a->currency !== 'BDT') throw new \RuntimeException('sslcommerz POS checkout requires BDT.');
        $data = $this->response(Http::asForm()->timeout(25)->post($this->sslBase($c) . '/gwprocess/v4/api.php', [
            'store_id' => $this->required($c, 'appkey'),
            'store_passwd' => $this->required($c, 'appsecret'),
            'total_amount' => (string) $a->expected_amount,
            'currency' => 'BDT', 'tran_id' => $a->attempt_uuid,
            'success_url' => route('payment.success'),
            'fail_url' => route('payment.failed'),
            'cancel_url' => route('payment.failed'),
            'ipn_url' => route('payment.callback', ['gateway' => 'sslcommerz']),
            'cus_name' => 'POS Customer',
            'cus_email' => $request->input('customer_email') ?: $request->user()->email,
            'cus_add1' => 'Store', 'cus_city' => 'Dhaka', 'cus_country' => 'Bangladesh',
            'cus_phone' => $request->input('customer_phone') ?: '00000000000',
            'shipping_method' => 'NO', 'product_name' => 'POS Sale',
            'product_category' => 'Retail', 'product_profile' => 'general',
        ]), 'sslcommerz');
        if (($data['status'] ?? '') !== 'SUCCESS' || empty($data['GatewayPageURL'])) {
            throw new \RuntimeException('sslcommerz did not return a payment page.');
        }
        return ['order_id' => $a->attempt_uuid, 'checkout_url' => $data['GatewayPageURL']];
    }

    private function sslcommerzStatus(PosPaymentAttempt $a, array $c): array
    {
        $data = $this->response(Http::timeout(20)->get($this->sslBase($c) . '/validator/api/merchantTransIDvalidationAPI.php', [
            'tran_id' => $a->order_id,
            'store_id' => $this->required($c, 'appkey'),
            'store_passwd' => $this->required($c, 'appsecret'),
            'format' => 'json',
        ]), 'sslcommerz');
        if (($data['APIConnect'] ?? '') !== 'DONE') {
            throw new \RuntimeException('sslcommerz validation API is unavailable.');
        }
        $payment = collect($data['element'] ?? [])->first(function ($row) use ($a) {
            return ($row['tran_id'] ?? '') === $a->order_id
                && in_array(strtoupper((string) ($row['status'] ?? '')), ['VALID', 'VALIDATED'], true)
                && (string) ($row['risk_level'] ?? '1') === '0';
        }) ?? [];
        return [
            'status' => $payment ? 'success' : 'pending',
            'amount' => $payment['amount'] ?? null, 'currency' => $payment['currency'] ?? null,
            'payment_id' => $payment['val_id'] ?? $a->order_id,
        ];
    }

    /** PayDunya (West Africa) charges in FCFA, in whole units. */
    private const PAYDUNYA_CURRENCIES = ['XOF', 'FCFA', 'CFA'];

    private function paydunyaBase(array $c): string
    {
        return strtolower((string) ($c['Mode'] ?? 'sandbox')) === 'live'
            ? 'https://app.paydunya.com/api/v1/checkout-invoice/'
            : 'https://app.paydunya.com/sandbox-api/v1/checkout-invoice/';
    }

    private function paydunyaHeaders(array $c): array
    {
        $headers = [
            'PAYDUNYA-MASTER-KEY' => $this->required($c, 'Master_Key'),
            'PAYDUNYA-PRIVATE-KEY' => $this->required($c, 'Private_Key'),
            'PAYDUNYA-TOKEN' => $this->required($c, 'Token'),
        ];
        if (trim((string) ($c['Public_Key'] ?? '')) !== '') {
            $headers['PAYDUNYA-PUBLIC-KEY'] = trim((string) $c['Public_Key']);
        }
        return $headers;
    }

    private function startPaydunya(PosPaymentAttempt $a, array $c): array
    {
        if (!in_array(strtoupper((string) $a->currency), self::PAYDUNYA_CURRENCIES, true)) {
            throw new \RuntimeException('PayDunya charges in FCFA (XOF). Set the sale currency to XOF to use it.');
        }
        if (bccomp((string) $a->expected_amount, bcadd((string) $a->expected_amount, '0', 0), 4) !== 0) {
            throw new \RuntimeException('PayDunya requires a whole FCFA amount.');
        }
        $amount = (int) bcadd((string) $a->expected_amount, '0', 0);
        $store = trim((string) (cache()->get('general_setting')->site_title ?? config('app.name', 'SalePro'))) ?: 'SalePro';
        $data = $this->response(Http::timeout(25)->withHeaders($this->paydunyaHeaders($c))->asJson()
            ->post($this->paydunyaBase($c) . 'create', [
                'invoice' => [
                    'total_amount' => $amount,
                    'description' => 'POS sale ' . $a->attempt_uuid,
                ],
                'store' => ['name' => mb_substr($store, 0, 100)],
                'actions' => [
                    'return_url' => route('payment.success'),
                    'cancel_url' => route('payment.success'),
                    'callback_url' => route('payment.callback', ['gateway' => 'paydunya']),
                ],
                'custom_data' => ['pos_attempt' => $a->attempt_uuid],
            ]), 'PayDunya');
        $token = (string) ($data['token'] ?? '');
        if ($token === '' && filter_var($data['response_text'] ?? '', FILTER_VALIDATE_URL)) {
            $token = basename(rtrim((string) $data['response_text'], '/'));
        }
        if ((string) ($data['response_code'] ?? '') !== '00' || $token === ''
            || !filter_var($data['response_text'] ?? '', FILTER_VALIDATE_URL)) {
            throw new \RuntimeException('PayDunya did not create a checkout invoice.');
        }
        return ['order_id' => $token, 'checkout_url' => (string) $data['response_text']];
    }

    private function paydunyaStatus(PosPaymentAttempt $a, array $c): array
    {
        $data = $this->response(Http::timeout(20)->withHeaders($this->paydunyaHeaders($c))
            ->get($this->paydunyaBase($c) . 'confirm/' . rawurlencode((string) $a->order_id)), 'PayDunya');
        if ((string) ($data['response_code'] ?? '') !== '00'
            || (string) data_get($data, 'invoice.token') !== (string) $a->order_id
            || (string) data_get($data, 'custom_data.pos_attempt') !== (string) $a->attempt_uuid) {
            throw new \RuntimeException('PayDunya invoice reference mismatch.');
        }
        $status = strtolower((string) ($data['status'] ?? ''));
        $total = data_get($data, 'invoice.total_amount');
        return [
            'status' => $status === 'completed' ? 'success'
                : (in_array($status, ['cancelled', 'canceled', 'failed'], true) ? 'failed' : 'pending'),
            // PayDunya invoices are always in FCFA; the currency was checked at start.
            'amount' => is_numeric($total) ? bcadd((string) $total, '0', 4) : null,
            'currency' => strtoupper((string) $a->currency),
            'payment_id' => (string) $a->order_id,
            'message' => $status === 'completed' ? null : ((string) ($data['fail_reason'] ?? '') ?: null),
        ];
    }
}

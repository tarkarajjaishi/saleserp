<?php

namespace Database\Seeders\Tenant;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The internal gateway registry for fresh installations and customer upgrades.
 * Add new payment providers here; never overwrite an existing merchant's setup.
 */
class PaymentGatewaySeeder extends Seeder
{
    private const GATEWAYS = [
        'PayPal' => ['Client ID,Client Secret;abcd1234,wxyz5678', 1],
        'Stripe' => ['Public Key,Private Key;efgh1234,stuv5678', 1],
        'Razorpay' => ['Key,Secret;rzp_test_Y4MCcpHfZNU6rR,3Hr7SDqaZ0G5waN0jsLgsiLx', 1],
        'Paystack' => ['public_Key,Secret_Key;pk_test_e8d220b7463d64569f0053e78534f38e6b10cf4a,sk_test_6d62cb976e1e0ab43f1e48b2934b0dfc7f32a1fe', 1],
        'Mollie' => ['api_key;test_dHar4XY7LxsDOtmnkVtjNVWXLSlXsM', 1],
        'Xendit' => ['secret_key,callback_token;xnd_development_aKJVKYbc4lHkEjcCLzWLrBsKs6jF6nbM6WaCMfnJerP3JW57CLis553XNRdDU,YPZxND92Mt8tdXntTYIEkRX802onZ5OcdKBUzycebuqYvN4n', 1],
        'bkash' => ['Mode,app_key,app_secret,username,password;sandbox,0vWQuCRGiUX7EPVjQDr0EUAYtc,jcUNPBgbcqEDedNKdvE4G1cAK7D3hCjmJccNPZZBq96QIxxwAMEx,01770618567,D7DaC<*E*eG', 1],
        'sslcommerz' => ['appkey,appsecret;12341234,asdfa23423', 1],
        'Mpesa' => ['Mode,consumer_Key,consumer_Secret,passkey,shortcode,TillNumber,TransactionType;sandbox,,,,,,CustomerPayBillOnline', 0],
        'Pesapal' => ['Mode,Consumer Key,Consumer Secret;sandbox,qkio1BGGYAXTu2JOfm7XSXNruoZsrqEW,osGQ364R49cXKeOYSpaOnT++rHs=', 1],
        'Moneipoint' => ['Mode,client_id,client_secret,terminal_serial;sandbox,api-client-3956952-7e1279e2-95d2-45e1-825a-3a28e0a35168,ZtH02Q%jQ$Imcf%W^B%q,C42P008D01909830', 1],
        'MtnMoMo' => ['Mode,subscription_key,api_user_id,api_key,country_code;sandbox,your_subscription_key,your_api_user_id,your_api_key,256', 1],
        'PayHere' => ['Mode,merchant_id,merchant_secret;sandbox,your_merchant_id,your_merchant_secret', 1],
        'Moyasar' => ['Mode,Publishable Key,Secret Key,Webhook Secret;test,pk_test_your_publishable_key,sk_test_your_secret_key,your_webhook_secret_token', 1],
        'OPay' => ['Mode,Merchant_ID,Public_Key,Secret_Key,Country;test,,,,NG', 0],
        'Paymob Oman' => ['Mode,Secret_Key,Public_Key,Integration_IDs,HMAC_Secret;test,,,,', 0],
        'PayDunya' => ['Mode,Master_Key,Public_Key,Private_Key,Token;sandbox,,,,', 0],
    ];

    public function run(): void
    {
        if (!Schema::hasTable('external_services')) {
            return;
        }

        $existing = DB::table('external_services')->where('type', 'payment')->get()->keyBy('name');
        foreach (self::GATEWAYS as $name => [$details, $active]) {
            $row = $existing->get($name);
            if ($row) {
                $modules = json_decode((string) $row->module_status, true);
                $modules = is_array($modules) ? $modules : [];
                $normalized = $modules;
                foreach (['pos', 'ecommerce'] as $channel) {
                    if (!array_key_exists($channel, $normalized)) {
                        $normalized[$channel] = false;
                    }
                }
                if ($normalized !== $modules) {
                    DB::table('external_services')->where('id', $row->id)
                        ->update(['module_status' => json_encode($normalized)]);
                }
                continue;
            }

            DB::table('external_services')->insert([
                'name' => $name,
                'type' => 'payment',
                'details' => $details,
                'module_status' => json_encode(['pos' => false, 'ecommerce' => true]),
                'active' => $active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}

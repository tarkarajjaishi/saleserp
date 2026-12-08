<?php

namespace App\Services\Payment;

/** The POS tender key is deliberately separate from the external-services label. */
final class PosGatewayCatalog
{
    public const GATEWAYS = [
        'paypal' => 'PayPal',
        'stripe' => 'Stripe',
        'razorpay' => 'Razorpay',
        'paystack' => 'Paystack',
        'mollie' => 'Mollie',
        'xendit' => 'Xendit',
        'bkash' => 'bkash',
        'sslcommerz' => 'sslcommerz',
        'mpesa' => 'Mpesa',
        'pesapal' => 'Pesapal',
        'moneipoint' => 'Moneipoint',
        'mtnmomo' => 'MtnMoMo',
        'payhere' => 'PayHere',
        'moyasar' => 'Moyasar',
        'opay' => 'OPay',
        'paymob-oman' => 'Paymob Oman',
        'paydunya' => 'PayDunya',
    ];

    public static function gatewayForMethod(string $method): ?string
    {
        $method = strtolower(trim($method));
        if ($method === 'upi') {
            return 'razorpay';
        }
        if ($method === 'paymob' || $method === 'paymob_oman') {
            return 'paymob-oman';
        }
        if ($method === 'ssl_commerz') {
            return 'sslcommerz';
        }
        return isset(self::GATEWAYS[$method]) ? $method : null;
    }

    public static function label(string $gateway): ?string
    {
        return self::GATEWAYS[$gateway] ?? null;
    }

    public static function methods(): array
    {
        return array_keys(self::GATEWAYS);
    }

    /** Gateway methods offered at POS by the single Payment Gateways setting. */
    public static function enabledPosMethods(iterable $services): array
    {
        return array_values(array_map(
            fn (array $option) => $option['key'],
            array_filter(self::settingsOptions($services), fn (array $option) => $option['status'] === 'active')
        ));
    }

    /** All POS-supported gateways, including ones not yet enabled in External Services. */
    public static function settingsOptions(iterable $services): array
    {
        $rows = [];
        foreach ($services as $service) {
            if (($service->type ?? 'payment') === 'payment') {
                $rows[$service->name] = $service;
            }
        }

        $displayNames = [
            'bkash' => 'bKash', 'sslcommerz' => 'SSLCommerz', 'mpesa' => 'M-Pesa',
            'moneipoint' => 'Moniepoint', 'mtnmomo' => 'MTN MoMo',
        ];
        $options = [];
        foreach (self::GATEWAYS as $key => $name) {
            $row = $rows[$name] ?? null;
            $modules = json_decode((string) ($row->module_status ?? ''), true);
            $options[] = [
                'key' => $key,
                'label' => $displayNames[$key] ?? $name,
                'status' => !$row ? 'missing'
                    : (!(bool) $row->active ? 'inactive'
                        : ((is_array($modules) && ($modules['pos'] ?? false) === true) ? 'active' : 'pos_disabled')),
            ];
        }

        return $options;
    }
}

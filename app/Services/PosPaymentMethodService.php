<?php

namespace App\Services;

use App\Models\PosSetting;
use Illuminate\Validation\ValidationException;

class PosPaymentMethodService
{
    private const BUILT_IN_OPTIONS = [
        'cash', 'card', 'credit', 'cheque', 'gift_card', 'deposit', 'paypal',
        'points', 'installment', 'upi', 'razorpay', 'pesapal', 'mpesa',
        'mtnmomo', 'payhere', 'stripe', 'moyasar', 'opay', 'paymob-oman',
        'moneipoint', 'bkash', 'sslcommerz', 'ssl_commerz', 'jazzcash', 'paystack',
        'mollie', 'xendit', 'paydunya',
    ];

    public function customMethods(?array $configuredOptions = null): array
    {
        $configuredOptions ??= explode(',', (string) (PosSetting::latest()->value('payment_options') ?? ''));
        $methods = [];

        foreach ($configuredOptions as $option) {
            $option = trim((string) $option);
            $normalized = strtolower($option);

            if ($option === '' || $normalized === '"none"' || in_array($normalized, self::BUILT_IN_OPTIONS, true)) {
                continue;
            }

            $methods[$normalized] ??= $option;
        }

        return array_values($methods);
    }

    public function resolveCustomer(mixed $value, ?array $configuredOptions = null): string
    {
        return $this->resolve($value, [
            '1' => 'Cash', 'cash' => 'Cash',
            '2' => 'Gift Card', 'gift_card' => 'Gift Card', 'gift card' => 'Gift Card',
            '3' => 'Credit Card', 'card' => 'Credit Card', 'credit_card' => 'Credit Card', 'credit card' => 'Credit Card',
            '4' => 'Cheque', 'cheque' => 'Cheque',
            '5' => 'Paypal', 'paypal' => 'Paypal',
            '6' => 'Deposit', 'deposit' => 'Deposit',
            '7' => 'Points', 'points' => 'Points',
        ], $configuredOptions);
    }

    public function resolvePurchase(mixed $value, ?array $configuredOptions = null): string
    {
        return $this->resolve($value, [
            '1' => 'Cash', 'cash' => 'Cash',
            '2' => 'Gift Card', 'gift_card' => 'Gift Card', 'gift card' => 'Gift Card',
            '3' => 'Credit Card', 'card' => 'Credit Card', 'credit_card' => 'Credit Card', 'credit card' => 'Credit Card',
            '4' => 'Cheque', 'cheque' => 'Cheque',
            '5' => 'Bank', 'bank' => 'Bank', 'bank_transfer' => 'Bank', 'bank transfer' => 'Bank',
        ], $configuredOptions);
    }

    public function resolveSupplier(mixed $value, ?array $configuredOptions = null): string
    {
        return $this->resolve($value, [
            'cash' => 'Cash',
            'bank' => 'Bank',
            'cheque' => 'Cheque',
        ], $configuredOptions);
    }

    private function resolve(mixed $value, array $coreMethods, ?array $configuredOptions): string
    {
        $submitted = trim((string) $value);
        $normalized = strtolower($submitted);

        if (isset($coreMethods[$normalized])) {
            return $coreMethods[$normalized];
        }

        foreach ($this->customMethods($configuredOptions) as $method) {
            if (strcasecmp($method, $submitted) === 0) {
                return $method;
            }
        }

        $message = app()->bound('translator')
            ? (__('db.payment_method_not_permitted') ?: 'This payment method is not configured.')
            : 'This payment method is not configured.';

        throw ValidationException::withMessages(['paid_by_id' => $message]);
    }
}

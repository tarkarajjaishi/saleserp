<?php

namespace App\Services\Domain;

use App\Exceptions\SaleValidationException;
use App\Services\PosPaymentMethodService;

/**
 * Validates new-sale tenders against the final server-priced invoice.
 * Credit Sale is a description of the outstanding balance, never a receipt.
 */
final class SaleCheckoutPaymentNormalizer
{
    private const METHODS = [
        '1', '2', '3', '4', '5', '6', '7',
        'cash', 'gift_card', 'gift card', 'credit_card', 'card', 'cheque',
        'paypal', 'deposit', 'points', 'upi', 'razorpay', 'credit_sale',
        'stripe', 'payhere', 'mpesa', 'm-pesa', 'mtnmomo', 'paystack',
        'mollie', 'xendit', 'bkash', 'sslcommerz', 'pesapal', 'moneipoint',
        'opay', 'paymob', 'paymob-oman', 'moyasar', 'ssl_commerz',
        'jazzcash', 'paydunya', 'external collection',
    ];

    /**
     * @return array{data: array, paid: string}
     */
    public function normalize(array $data, string $finalTotal, int $precision = 2): array
    {
        $precision = max(0, min(4, $precision));
        $payable = $this->amount($finalTotal, 'grand_total', $precision);
        $methods = $data['paid_by_id'] ?? ($data['paying_method'] ?? []);
        $paid = $data['paid_amount'] ?? [];
        $tendered = $data['paying_amount'] ?? [];
        $hasArray = is_array($methods) || is_array($paid) || is_array($tendered);
        $methods = is_array($methods) ? array_values($methods) : [$methods];
        $paid = is_array($paid) ? array_values($paid) : [$paid];
        $tendered = is_array($tendered) ? array_values($tendered) : [$tendered];
        if (count($methods) === 1 && count($paid) === 1 && $tendered === []
            && !is_array($data['paid_amount'] ?? null)) {
            $tendered = $paid;
        }

        // The Add Sale form previously submitted its hidden, blank payment row
        // for Pending and Due sales. Treat only that entire row as zero.
        if (in_array((string) ($data['payment_status'] ?? ''), ['1', '2'], true)
            && count($methods) === 1 && count($paid) === 1 && count($tendered) === 1
            && trim((string) $paid[0]) === '' && trim((string) $tendered[0]) === '') {
            $paid[0] = '0';
            $tendered[0] = '0';
        }

        // A completely unpaid sale may have an empty checkout. A single blank
        // zero row is also emitted by the existing Credit Sale modal.
        if ($methods === [] && $paid === [] && $tendered === []) {
            return ['data' => $data + ['paid_amount' => []], 'paid' => '0.0000'];
        }
        if ($methods === [] && count($paid) === 1 && $tendered === []
            && bccomp($this->amount($paid[0], 'paid_amount', $precision), '0', 4) === 0) {
            $data['paid_amount'] = is_array($data['paid_amount'] ?? null) ? ['0.0000'] : '0.0000';
            return ['data' => $data, 'paid' => '0.0000'];
        }
        if (count($methods) !== count($paid)
            || ($tendered !== [] && count($tendered) !== count($paid))) {
            throw new SaleValidationException('Payment method, allocation and tender arrays must have matching lengths.');
        }
        if ($hasArray && !is_array($data['paid_amount'] ?? null) && count($methods) !== 1) {
            throw new SaleValidationException('Payment allocations must use the same row shape as the payment methods.');
        }

        $allocated = '0.0000';
        $creditRows = 0;
        $creditAmount = '0.0000';
        foreach ($paid as $index => $rawAmount) {
            $method = strtolower(trim((string) ($methods[$index] ?? '')));
            $amount = $this->amount($rawAmount, 'paid_amount', $precision);
            $tender = $this->amount($tendered[$index] ?? $rawAmount, 'paying_amount', $precision);
            if ($method === '' && bccomp($amount, '0', 4) === 0 && bccomp($tender, '0', 4) === 0) {
                $paid[$index] = '0.0000';
                continue;
            }
            $customMethods = in_array($method, self::METHODS, true) || !app()->bound('db')
                ? [] : app(PosPaymentMethodService::class)->customMethods();
            if (!in_array($method, self::METHODS, true)
                && !in_array($method, array_map('strtolower', $customMethods), true)) {
                throw new SaleValidationException('Unsupported payment method.');
            }
            if ($method === 'credit_sale') {
                $creditRows++;
                $creditAmount = $amount;
                if ($creditRows > 1) {
                    throw new SaleValidationException('Only one Credit Sale balance row is allowed.');
                }
                $paid[$index] = '0.0000';
                if ($tendered !== []) $tendered[$index] = '0.0000';
                continue;
            }
            if (!in_array($method, ['1', 'cash'], true) && bccomp($tender, $amount, 4) !== 0) {
                throw new SaleValidationException('Non-cash tender must equal its payment allocation.');
            }
            if (in_array($method, ['1', 'cash'], true) && bccomp($tender, $amount, 4) < 0) {
                throw new SaleValidationException('Cash tender cannot be less than its payment allocation.');
            }
            $allocated = bcadd($allocated, $amount, 4);
            $paid[$index] = $amount;
            if ($tendered !== []) $tendered[$index] = $tender;
        }

        if (bccomp($allocated, $payable, 4) > 0) {
            throw new SaleValidationException('Payment allocations exceed the final invoice total.');
        }
        if ($creditRows && bccomp($creditAmount, '0', 4) > 0
            && bccomp($creditAmount, bcsub($payable, $allocated, 4), 4) !== 0) {
            throw new SaleValidationException('Credit Sale amount must equal the outstanding invoice balance.');
        }
        $data['paid_amount'] = $hasArray ? $paid : ($paid[0] ?? '0.0000');
        if ($tendered !== []) $data['paying_amount'] = $hasArray ? $tendered : $tendered[0];
        return ['data' => $data, 'paid' => $allocated];
    }

    private function amount(mixed $raw, string $field, int $precision): string
    {
        $value = trim((string) $raw);
        if (!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $value)) {
            throw new SaleValidationException("Invalid {$field} amount.");
        }
        $parts = explode('.', $value, 2);
        if (isset($parts[1]) && (strlen($parts[1]) > 4
            || (strlen($parts[1]) > $precision
                && bccomp($value, bcadd($value, '0', $precision), 4) !== 0))) {
            throw new SaleValidationException("Invalid {$field} precision.");
        }
        return bcadd($value, '0', 4);
    }
}

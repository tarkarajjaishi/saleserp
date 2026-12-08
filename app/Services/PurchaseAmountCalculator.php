<?php

namespace App\Services;

use App\Services\Accounting\CurrencyNormalizationService;
use InvalidArgumentException;

/** Decimal arithmetic shared by purchase validation, persistence and tests. */
class PurchaseAmountCalculator
{
    public const UNIT_SCALE = 10;
    public const WORK_SCALE = 18;
    public const MAX_AMOUNT = '99999999999.9999';

    public function number($value, string $label, bool $positive = false): string
    {
        if (is_int($value)) {
            $value = (string) $value;
        } elseif (is_float($value) && is_finite($value)) {
            $value = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        }
        if (!is_string($value) || !preg_match('/^(?:[0-9]+(?:\.[0-9]{0,10})?|\.[0-9]{1,10})$/D', trim($value))) {
            throw new InvalidArgumentException($label.' must be a non-negative decimal with at most 10 decimal places.');
        }
        $value = trim($value);
        if (str_starts_with($value, '.')) $value = '0'.$value;
        if (str_ends_with($value, '.')) $value .= '0';
        if (bccomp($value, self::MAX_AMOUNT, self::WORK_SCALE) > 0 || ($positive && bccomp($value, '0', self::WORK_SCALE) <= 0)) {
            throw new InvalidArgumentException($label.' is outside the supported range.');
        }
        return bcadd($value, '0', self::UNIT_SCALE);
    }

    public function round(string $value, int $scale): string
    {
        return CurrencyNormalizationService::roundHalfUp($value, $scale);
    }

    public function margin($value): string
    {
        if (is_float($value) && is_finite($value)) $value = sprintf('%.10F', $value);
        if (is_int($value)) $value = (string) $value;
        $negative = is_string($value) && str_starts_with(trim($value), '-');
        $magnitude = $this->number($negative ? substr(trim($value), 1) : $value, 'Profit margin');
        return $negative && bccomp($magnitude, '0', self::UNIT_SCALE) !== 0 ? '-'.$magnitude : $magnitude;
    }

    public function line(array $input, int $taxMethod, int $amountScale): array
    {
        $amountScale = max(0, min(4, $amountScale));
        $qty = $this->number($input['qty'] ?? null, 'Quantity', true);
        $cost = $this->number($input['raw_unit_cost'] ?? null, 'Unit cost');
        $discount = $this->number($input['unit_discount'] ?? '0', 'Unit discount');
        $rate = $this->number($input['tax_rate'] ?? '0', 'Tax rate');
        if (bccomp($discount, $cost, self::UNIT_SCALE) > 0) {
            throw new InvalidArgumentException('Unit discount cannot exceed unit cost.');
        }
        if (bccomp($rate, '100', self::UNIT_SCALE) > 0 || !in_array($taxMethod, [1, 2], true)) {
            throw new InvalidArgumentException('The purchase tax rate or product tax method is invalid.');
        }
        $afterDiscount = bcsub($cost, $discount, self::WORK_SCALE);
        $taxFactor = bcdiv(bcadd('100', $rate, self::WORK_SCALE), '100', self::WORK_SCALE);
        if ($taxMethod === 1) {
            $net = $afterDiscount;
            $gross = bcmul($net, $taxFactor, self::WORK_SCALE);
        } else {
            $gross = $afterDiscount;
            $net = bcdiv($gross, $taxFactor, self::WORK_SCALE);
        }
        $lineGross = bcmul($gross, $qty, self::WORK_SCALE);
        $lineTax = bcmul(bcsub($gross, $net, self::WORK_SCALE), $qty, self::WORK_SCALE);
        if (bccomp($lineGross, self::MAX_AMOUNT, self::WORK_SCALE) > 0) {
            throw new InvalidArgumentException('The purchase line total exceeds the accounting amount limit.');
        }
        return [
            'raw_unit_cost' => $cost,
            'unit_discount' => $discount,
            'unit_cost' => $this->round($gross, self::UNIT_SCALE),
            'net_unit_cost' => $this->round($net, self::UNIT_SCALE),
            'discount' => $this->round(bcmul($discount, $qty, self::WORK_SCALE), $amountScale),
            'tax_rate' => $rate,
            'tax' => $this->round($lineTax, $amountScale),
            'subtotal' => $this->round($lineGross, $amountScale),
            'tax_method_snapshot' => $taxMethod,
        ];
    }

    public function header(string $totalCost, $taxRate, $discount, $shipping, int $amountScale, bool $discountAllocated = false): array
    {
        $amountScale = max(0, min(4, $amountScale));
        $totalCost = $this->number($totalCost, 'Purchase total');
        $rate = $this->number($taxRate ?? '0', 'Order tax rate');
        $discount = $this->round($this->number($discount ?? '0', 'Order discount'), $amountScale);
        $shipping = $this->round($this->number($shipping ?? '0', 'Shipping cost'), $amountScale);
        if (bccomp($rate, '100', self::UNIT_SCALE) > 0) {
            throw new InvalidArgumentException('Order tax rate cannot exceed 100.');
        }
        if (!$discountAllocated && bccomp($discount, $totalCost, self::UNIT_SCALE) > 0) {
            throw new InvalidArgumentException('Order discount cannot exceed the purchase line total.');
        }
        $taxable = $discountAllocated ? $totalCost : bcsub($totalCost, $discount, self::WORK_SCALE);
        $tax = $discountAllocated ? $this->round('0', $amountScale)
            : $this->round(bcdiv(bcmul($taxable, $rate, self::WORK_SCALE), '100', self::WORK_SCALE), $amountScale);
        $grand = bcadd(bcadd($taxable, $tax, self::WORK_SCALE), $shipping, self::WORK_SCALE);
        if (bccomp($grand, self::MAX_AMOUNT, self::WORK_SCALE) > 0) {
            throw new InvalidArgumentException('The purchase total exceeds the accounting amount limit.');
        }
        return [
            'order_tax_rate' => $rate, 'order_tax' => $tax,
            'order_discount' => $discount, 'shipping_cost' => $shipping,
            'grand_total' => $this->round($grand, $amountScale),
        ];
    }
}

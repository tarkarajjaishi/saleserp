<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Corecave\Zatca\Invoice\LineItem;
use InvalidArgumentException;

/** Shared contract for the currently supported, unadjusted transaction adapter. */
class ZatcaInvoiceArithmetic
{
    public function assertNoAdjustments(array $amounts, array $adjustments = []): void
    {
        if ($adjustments !== []) {
            throw new InvalidArgumentException('Document adjustments are not yet connected to the live transaction adapter.');
        }
        foreach (['order_discount', 'coupon_discount', 'shipping_cost', 'service_charge', 'order_tax_rate', 'order_tax'] as $field) {
            if (bccomp($this->decimal($amounts[$field] ?? 0, 6), '0', 6) !== 0) {
                throw new InvalidArgumentException('Unsupported fiscal adjustment: '.$field.'. Complete its pricing/allocation mapping before submission.');
            }
        }
    }

    public function assertUnadjusted(array $lines, mixed $grandTotal, mixed $vatTotal): void
    {
        if ($lines === []) {
            throw new InvalidArgumentException('At least one fiscal invoice line is required.');
        }
        $grossSum = $taxSum = '0.00';
        $categoryLines = [];
        $categoryTaxSums = [];
        foreach ($lines as $index => $line) {
            $base = $this->decimal($line['taxable_amount'] ?? null, 2);
            $tax = $this->decimal($line['vat_amount'] ?? null, 2);
            $gross = $this->decimal($line['line_total'] ?? null, 2);
            $rate = $this->decimal($line['vat_rate'] ?? null, 2);
            $quantity = $this->decimal($line['quantity'] ?? null, 6);
            if (bccomp($quantity, '0', 6) <= 0 || bccomp($rate, '0', 2) <= 0 || bccomp($rate, '100', 2) > 0) {
                throw new InvalidArgumentException('Positive quantities and explicitly mapped standard VAT rates are required.');
            }
            $expectedTax = bcadd(bcdiv(bcmul($base, $rate, 4), '100', 6), '0.005', 2);
            if ($tax !== $expectedTax || $gross !== bcadd($base, $tax, 2)) {
                throw new InvalidArgumentException('Fiscal line '.($index + 1).' has inconsistent taxable amount, VAT or total.');
            }
            // Reproduce the adapter's net-price reconstruction and pinned package
            // arithmetic now, before stock/payment writes, not only at signing.
            $price = $line['unit_price'] ?? round((float) $base / (float) $quantity, 6);
            $price = $this->decimal($price, 6);
            $packageLine = LineItem::fromArray(['name' => 'Arithmetic check', 'quantity' => $quantity,
                'unit_price' => $price, 'vat_rate' => (float) $rate, 'discount' => 0]);
            if ($this->decimal($packageLine->getSubtotal(), 2) !== $base
                || $this->decimal($packageLine->getVatAmount(), 2) !== $tax
                || $this->decimal($packageLine->getTotal(), 2) !== $gross) {
                throw new InvalidArgumentException('Fiscal line '.($index + 1).' cannot preserve its amounts at the supported unit-price precision.');
            }
            $categoryLines[] = ['taxable_amount' => $base, 'vat_rate' => $rate];
            $categoryTaxSums[$rate] = bcadd($categoryTaxSums[$rate] ?? '0.00', $tax, 2);
            $grossSum = bcadd($grossSum, $gross, 2);
            $taxSum = bcadd($taxSum, $tax, 2);
        }
        $totals = (new ZatcaAdjustmentCalculator)->calculate($categoryLines);
        foreach ($totals['vat_breakdown'] as $category) {
            if ($categoryTaxSums[$category['vat_rate']] !== $category['vat_amount']) {
                throw new InvalidArgumentException('VAT rounding across these lines needs category-level allocation. The current adapter cannot issue this combination.');
            }
        }
        if ($this->decimal($grandTotal, 2) !== $grossSum || $this->decimal($vatTotal, 2) !== $taxSum) {
            throw new InvalidArgumentException('Fiscal invoice totals must exactly match the saved line amounts and VAT, including every halala.');
        }
    }

    /** No silent rounding of input money; permit only float representation noise. */
    public function decimal(mixed $value, int $scale = 2): string
    {
        if (! in_array($scale, [2, 6], true)) {
            throw new InvalidArgumentException('Unsupported fiscal precision.');
        }
        if (is_float($value)) {
            if (! is_finite($value) || $value < 0 || $value >= 1000000000000) {
                throw new InvalidArgumentException('Fiscal numbers must be finite and non-negative.');
            }
            $formatted = number_format($value, $scale, '.', '');
            if (abs($value - (float) $formatted) > 0.00000001) {
                throw new InvalidArgumentException('Fiscal amount/quantity exceeds the supported decimal precision.');
            }
            return $formatted;
        }
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^\d{1,12}(?:\.\d{1,6})?$/D', (string) $value)
            || bccomp((string) $value, bcadd((string) $value, '0', $scale), 6) !== 0) {
            throw new InvalidArgumentException('Fiscal amount/quantity must be a non-negative decimal at the supported precision.');
        }
        return bcadd((string) $value, '0', $scale);
    }
}

<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Versioned, invoice-wide gross discounts. Not yet enabled in live checkout. */
class ZatcaGrossDiscountPlan
{
    private const REASONS = ['order_discount' => 'Order discount', 'coupon_discount' => 'Coupon discount'];

    public function calculate(array $lines, array $discounts, array $charges = []): array
    {
        if ($charges !== []) { return (new ZatcaChargePricingPlan)->calculate($lines, $discounts, $charges); }
        if (array_diff(array_keys($discounts), array_keys(self::REASONS)) !== []) {
            throw new InvalidArgumentException('Only invoice-wide order/coupon discounts are supported by this plan.');
        }
        $arithmetic = new ZatcaInvoiceArithmetic;
        $allocator = new ZatcaAmountAllocator;
        $originals = $states = $groups = [];
        $originalGross = $originalVat = '0.00';
        foreach ($lines as $line) {
            $id = $line['source_line_id'] ?? null;
            if ((! is_int($id) && ! is_string($id)) || ! preg_match('/^[1-9][0-9]{0,17}$/D', (string) $id) || isset($originals[$id])) {
                throw new InvalidArgumentException('Distinct, persisted original sale-line IDs are required.');
            }
            $original = ['source_line_id' => (string) $id,
                'quantity' => $arithmetic->decimal($line['quantity'] ?? null, 6),
                'taxable_amount' => $arithmetic->decimal($line['taxable_amount'] ?? null),
                'vat_rate' => $arithmetic->decimal($line['vat_rate'] ?? null),
                'vat_amount' => $arithmetic->decimal($line['vat_amount'] ?? null),
                'line_total' => $arithmetic->decimal($line['line_total'] ?? null)];
            $originals[$id] = $original;
            $states[$id] = ['taxable_amount' => $original['taxable_amount'], 'vat_amount' => $original['vat_amount']];
            $rate = $original['vat_rate'];
            $groups[$rate] ??= ['taxable_amount' => '0.00', 'vat_amount' => '0.00'];
            foreach (['taxable_amount', 'vat_amount'] as $field) {
                $groups[$rate][$field] = bcadd($groups[$rate][$field], $original[$field], 2);
            }
            $originalGross = bcadd($originalGross, $original['line_total'], 2);
            $originalVat = bcadd($originalVat, $original['vat_amount'], 2);
        }
        ksort($originals, SORT_STRING);
        ksort($states, SORT_STRING);
        ksort($groups, SORT_STRING);
        $arithmetic->assertUnadjusted(array_values($originals), $originalGross, $originalVat);
        $inputs = $adjustments = [];
        $grossDiscountTotal = '0.00';
        // Fixed sequence: an order discount precedes the invoice-wide coupon.
        foreach (self::REASONS as $source => $reason) {
            $amount = array_key_exists($source, $discounts) ? $discounts[$source] : '0.00';
            if (! is_string($amount) || ! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $amount)) {
                throw new InvalidArgumentException('Gross discounts must be non-negative decimal strings with at most two decimals.');
            }
            $amount = $inputs[$source] = bcadd($amount, '0', 2);
            $weights = [];
            foreach ($groups as $rate => $group) {
                $weights[$rate] = bcadd($group['taxable_amount'], $group['vat_amount'], 2);
            }
            $available = array_reduce($weights, fn ($sum, $weight) => bcadd($sum, $weight, 2), '0.00');
            if (bccomp($amount, $available, 2) > 0) {
                throw new InvalidArgumentException('Gross discount exceeds the remaining invoice amount.');
            }
            $grossDiscountTotal = bcadd($grossDiscountTotal, $amount, 2);
            foreach ($allocator->split($amount, $weights) as $rate => $grossShare) {
                if (bccomp($grossShare, '0', 2) === 0) { continue; }
                $group = $groups[$rate];
                $targetGross = bcsub($weights[$rate], $grossShare, 2);
                $targetNet = $this->netForExactGross($targetGross, (string) $rate);
                $targetVat = bcsub($targetGross, $targetNet, 2);
                $netDiscount = bcsub($group['taxable_amount'], $targetNet, 2);
                $vatReduction = bcsub($group['vat_amount'], $targetVat, 2);
                $netWeights = $vatWeights = [];
                foreach ($originals as $id => $line) {
                    if ($line['vat_rate'] === (string) $rate) {
                        $netWeights[$id] = $states[$id]['taxable_amount'];
                        $vatWeights[$id] = $states[$id]['vat_amount'];
                    }
                }
                $netShares = $allocator->split($netDiscount, $netWeights);
                // Allocate reductions, not newly rounded per-line VAT. This never
                // increases a line's VAT or exceeds its original creditable amount.
                $vatShares = $allocator->split($vatReduction, $vatWeights);
                $lineShares = [];
                foreach ($netShares as $id => $netShare) {
                    $states[$id]['taxable_amount'] = bcsub($states[$id]['taxable_amount'], $netShare, 2);
                    $states[$id]['vat_amount'] = bcsub($states[$id]['vat_amount'], $vatShares[$id], 2);
                    $lineShares[] = ['source_line_id' => (string) $id, 'net_allowance' => $netShare,
                        'vat_reduction' => $vatShares[$id], 'gross_discount' => bcadd($netShare, $vatShares[$id], 2)];
                }
                $adjustments[] = ['kind' => 'allowance', 'source' => $source, 'reason' => $reason,
                    'amount' => $netDiscount, 'vat_rate' => (string) $rate, 'gross_amount' => $grossShare,
                    'vat_reduction' => $vatReduction, 'line_allocations' => $lineShares];
                $groups[$rate] = ['taxable_amount' => $targetNet, 'vat_amount' => $targetVat];
            }
        }
        $allocations = [];
        foreach ($originals as $id => $original) {
            $remaining = $states[$id];
            $allocations[] = ['source_line_id' => (string) $id,
                'net_allowance' => bcsub($original['taxable_amount'], $remaining['taxable_amount'], 2),
                'vat_reduction' => bcsub($original['vat_amount'], $remaining['vat_amount'], 2),
                'remaining_taxable' => $remaining['taxable_amount'], 'remaining_vat' => $remaining['vat_amount'],
                'remaining_gross' => bcadd($remaining['taxable_amount'], $remaining['vat_amount'], 2)];
        }
        $totals = (new ZatcaAdjustmentCalculator)->calculate(array_values($originals), $adjustments);
        if ($totals['tax_inclusive_amount'] !== bcsub($originalGross, $grossDiscountTotal, 2)) {
            throw new InvalidArgumentException('Gross discount and fiscal totals do not reconcile.');
        }
        return ['version' => 1, 'currency' => 'SAR', 'scope' => 'invoice_wide_discounts',
            'original_lines' => array_values($originals), 'inputs' => $inputs,
            'original_gross' => $originalGross, 'gross_discount_total' => $grossDiscountTotal,
            'document_adjustments' => $adjustments, 'line_allocations' => $allocations, 'totals' => $totals];
    }

    /** Recompute from frozen inputs, not from current product prices/settings. */
    public function restore(array $stored): array
    {
        if (!in_array($stored['version'] ?? null, [1, 2], true) || ! is_array($stored['original_lines'] ?? null) || ! is_array($stored['inputs'] ?? null)) {
            throw new InvalidArgumentException('Unsupported or incomplete stored pricing plan.');
        }
        $expected = $this->calculate($stored['original_lines'], $stored['inputs'], $stored['version'] === 2 ? (array) ($stored['charge_inputs'] ?? []) : []);
        if ($this->canonical($expected) !== $this->canonical($stored)) {
            throw new InvalidArgumentException('Stored pricing allocations/totals do not match their frozen inputs.');
        }
        return $expected;
    }

    private function canonical(array $value): array
    {
        if (! array_is_list($value)) { ksort($value, SORT_STRING); }
        foreach ($value as $key => $item) {
            if (is_array($item)) { $value[$key] = $this->canonical($item); }
        }
        return $value;
    }

    private function netForExactGross(string $gross, string $rate): string
    {
        $grossCents = bcmul($gross, '100', 0);
        $rateBasisPoints = bcmul($rate, '100', 0);
        $floor = bcdiv(bcmul($grossCents, '10000', 0), bcadd('10000', $rateBasisPoints, 0), 0);
        foreach ([$floor, bcadd($floor, '1', 0)] as $netCents) {
            $vatCents = bcdiv(bcadd(bcmul($netCents, $rateBasisPoints, 0), '5000', 0), '10000', 0);
            if (bccomp(bcadd($netCents, $vatCents, 0), $grossCents, 0) === 0) {
                return bcdiv($netCents, '100', 2);
            }
        }
        throw new InvalidArgumentException('This gross discount requires an explicit rounding policy at VAT rate '.$rate.'. No payable amount was changed.');
    }
}

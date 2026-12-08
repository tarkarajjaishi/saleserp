<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Frozen category-aware item pricing candidate. Not a live checkout adapter. */
class ZatcaCategorizedPricingPlan
{
    public function calculate(array $lines, array $discounts): array
    {
        if (!array_is_list($lines) || $lines === [] || array_diff(array_keys($discounts), ['order_discount', 'coupon_discount'])) {
            throw new InvalidArgumentException('Explicit item lines and order/coupon discounts are required.');
        }
        $math = new ZatcaInvoiceArithmetic;
        $allocator = new ZatcaAmountAllocator;
        $originals = $groups = $states = [];
        $originalGross = $originalNet = '0.00';
        foreach ($lines as $line) {
            $id = $line['source_line_id'] ?? null;
            if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]{0,17}$/D', (string) $id) || isset($originals[$id])) {
                throw new InvalidArgumentException('Each categorized item requires a distinct source line ID.');
            }
            $tax = $this->tax($line['tax'] ?? null);
            $original = ['source_line_id' => (string) $id, 'quantity' => $math->decimal($line['quantity'] ?? null, 6),
                'taxable_amount' => $math->decimal($line['taxable_amount'] ?? null), 'vat_rate' => $tax['rate'],
                'vat_amount' => $math->decimal($line['vat_amount'] ?? null), 'line_total' => $math->decimal($line['line_total'] ?? null), 'tax' => $tax];
            if (isset($line['vat_rate']) && $math->decimal($line['vat_rate']) !== $tax['rate']) {
                throw new InvalidArgumentException('Line VAT rate differs from its frozen classification.');
            }
            $this->assertLines([$original]);
            $key = $this->key($tax);
            $originals[$id] = $original;
            $states[$id] = ['net' => $original['taxable_amount'], 'vat' => $original['vat_amount']];
            $groups[$key] ??= ['tax' => $tax, 'ids' => [], 'net' => '0.00', 'vat' => '0.00'];
            $groups[$key]['ids'][] = (string) $id;
            $groups[$key]['net'] = bcadd($groups[$key]['net'], $original['taxable_amount'], 2);
            $groups[$key]['vat'] = bcadd($groups[$key]['vat'], $original['vat_amount'], 2);
            $originalGross = bcadd($originalGross, $original['line_total'], 2);
            $originalNet = bcadd($originalNet, $original['taxable_amount'], 2);
        }
        ksort($originals, SORT_STRING);
        ksort($groups, SORT_STRING);
        $this->assertLines(array_values($originals));
        $inputs = $adjustments = [];
        $discountTotal = $allowanceTotal = '0.00';
        foreach (['order_discount' => 'Order discount', 'coupon_discount' => 'Coupon discount'] as $source => $reason) {
            $amount = $discounts[$source] ?? '0.00';
            if (!is_string($amount)) { throw new InvalidArgumentException('Gross discounts must be decimal strings.'); }
            $amount = $inputs[$source] = $math->decimal($amount);
            $weights = array_map(fn ($group) => bcadd($group['net'], $group['vat'], 2), $groups);
            $available = array_reduce($weights, fn ($sum, $value) => bcadd($sum, $value, 2), '0.00');
            if (bccomp($amount, $available, 2) > 0) { throw new InvalidArgumentException('Discount exceeds remaining categorized invoice amount.'); }
            $discountTotal = bcadd($discountTotal, $amount, 2);
            foreach ($allocator->split($amount, $weights) as $key => $share) {
                if ($share === '0.00') { continue; }
                $group = $groups[$key];
                $gross = bcsub($weights[$key], $share, 2);
                $net = $this->netForGross($gross, $group['tax']['rate']);
                $vat = bcsub($gross, $net, 2);
                $netDiscount = bcsub($group['net'], $net, 2);
                $vatReduction = bcsub($group['vat'], $vat, 2);
                $netWeights = $vatWeights = [];
                foreach ($group['ids'] as $id) { $netWeights[$id] = $states[$id]['net']; $vatWeights[$id] = $states[$id]['vat']; }
                $nets = $allocator->split($netDiscount, $netWeights);
                $vats = $allocator->split($vatReduction, $vatWeights);
                $shares = [];
                foreach ($nets as $id => $reduction) {
                    $states[$id]['net'] = bcsub($states[$id]['net'], $reduction, 2);
                    $states[$id]['vat'] = bcsub($states[$id]['vat'], $vats[$id], 2);
                    $shares[] = ['source_line_id' => (string) $id, 'net_allowance' => $reduction,
                        'vat_reduction' => $vats[$id], 'gross_discount' => bcadd($reduction, $vats[$id], 2)];
                }
                $adjustments[] = ['kind' => 'allowance', 'source' => $source, 'reason' => $reason,
                    'tax' => $group['tax'], 'amount' => $netDiscount, 'vat_rate' => $group['tax']['rate'],
                    'gross_amount' => $share, 'vat_reduction' => $vatReduction, 'line_allocations' => $shares];
                $allowanceTotal = bcadd($allowanceTotal, $netDiscount, 2);
                $groups[$key]['net'] = $net;
                $groups[$key]['vat'] = $vat;
            }
        }
        $allocations = $breakdown = [];
        $netTotal = $vatTotal = '0.00';
        foreach ($originals as $id => $line) {
            $allocations[] = ['source_line_id' => (string) $id, 'tax' => $line['tax'],
                'net_allowance' => bcsub($line['taxable_amount'], $states[$id]['net'], 2),
                'vat_reduction' => bcsub($line['vat_amount'], $states[$id]['vat'], 2),
                'remaining_taxable' => $states[$id]['net'], 'remaining_vat' => $states[$id]['vat'],
                'remaining_gross' => bcadd($states[$id]['net'], $states[$id]['vat'], 2)];
        }
        foreach ($groups as $group) {
            $netTotal = bcadd($netTotal, $group['net'], 2);
            $vatTotal = bcadd($vatTotal, $group['vat'], 2);
            $breakdown[] = ['tax' => $group['tax'], 'taxable_amount' => $group['net'], 'vat_amount' => $group['vat']];
        }
        $gross = bcadd($netTotal, $vatTotal, 2);
        if (in_array('O', array_column(array_column($breakdown, 'tax'), 'category'), true)) {
            foreach ($adjustments as $adjustment) {
                if ($adjustment['tax']['category'] !== 'O') {
                    throw new InvalidArgumentException('An outside-scope breakdown cannot be combined with a non-outside-scope document allowance (BR-O-13).');
                }
            }
        }
        if ($gross !== bcsub($originalGross, $discountTotal, 2) || $netTotal !== bcsub($originalNet, $allowanceTotal, 2)) {
            throw new InvalidArgumentException('Categorized totals do not reconcile.');
        }
        return ['version' => 3, 'scope' => 'categorized_item_discounts', 'currency' => 'SAR',
            'original_lines' => array_values($originals), 'inputs' => $inputs, 'original_gross' => $originalGross,
            'gross_discount_total' => $discountTotal, 'document_adjustments' => $adjustments, 'line_allocations' => $allocations,
            'totals' => ['line_extension_amount' => $originalNet, 'allowance_total' => $allowanceTotal, 'charge_total' => '0.00',
                'tax_exclusive_amount' => $netTotal, 'vat_total' => $vatTotal, 'tax_inclusive_amount' => $gross, 'vat_breakdown' => $breakdown]];
    }

    public function restore(array $stored): array
    {
        if (($stored['version'] ?? null) !== 3 || !is_array($stored['original_lines'] ?? null) || !is_array($stored['inputs'] ?? null)) {
            throw new InvalidArgumentException('Unsupported categorized pricing evidence.');
        }
        $expected = $this->calculate($stored['original_lines'], $stored['inputs']);
        if ($this->canonical($stored) !== $this->canonical($expected)) { throw new InvalidArgumentException('Categorized pricing differs from its frozen inputs.'); }
        return $expected;
    }

    public function tax(mixed $tax): array
    {
        if (!is_array($tax) || array_diff(array_keys($tax), ['category', 'rate', 'reason_code', 'reason_text'])) {
            throw new InvalidArgumentException('Explicit frozen tax classification is required.');
        }
        return (new ZatcaTaxCategory)->normalize(array_diff_key($tax, ['rate' => true]), $tax['rate'] ?? null);
    }

    public function key(array $tax): string { return json_encode($this->tax($tax), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE); }

    /** Category-aware validation; does not infer a reason or legal eligibility. */
    public function assertLines(array $lines): void
    {
        $standard = [];
        foreach ($lines as $line) {
            $tax = $this->tax($line['tax'] ?? null);
            if ((new ZatcaInvoiceArithmetic)->decimal($line['vat_rate'] ?? null) !== $tax['rate']) {
                throw new InvalidArgumentException('Line rate and frozen tax classification differ.');
            }
            if ($tax['category'] === 'S') { $standard[] = $line; continue; }
            $math = new ZatcaInvoiceArithmetic;
            $qty = $math->decimal($line['quantity'] ?? null, 6);
            $net = $math->decimal($line['taxable_amount'] ?? null);
            if (bccomp($qty, '0', 6) <= 0 || $math->decimal($line['vat_amount'] ?? null) !== '0.00'
                || $math->decimal($line['vat_rate'] ?? null) !== '0.00' || $math->decimal($line['line_total'] ?? null) !== $net) {
                throw new InvalidArgumentException('Non-standard line quantity/net/VAT/gross is inconsistent.');
            }
            $price = isset($line['unit_price']) ? $math->decimal($line['unit_price'], 6) : $this->unitPrice($net, $qty);
            if (bcadd(bcmul($price, $qty, 12), '0.005', 2) !== $net) {
                throw new InvalidArgumentException('Non-standard line cannot preserve amounts at supported unit-price precision.');
            }
        }
        if ($standard !== []) {
            $sum = fn ($field) => array_reduce($standard, fn ($n, $line) => bcadd($n, $line[$field], 2), '0.00');
            (new ZatcaInvoiceArithmetic)->assertUnadjusted($standard, $sum('line_total'), $sum('vat_amount'));
        }
    }

    public function unitPrice(string $net, string $qty): string
    {
        if (bccomp($qty, '0', 6) <= 0) { throw new InvalidArgumentException('Positive quantity required.'); }
        return bcadd(bcdiv($net, $qty, 12), '0.0000005', 6);
    }

    public function canonical(array $value): array
    {
        if (!array_is_list($value)) { ksort($value, SORT_STRING); }
        foreach ($value as $key => $item) { if (is_array($item)) { $value[$key] = $this->canonical($item); } }
        return $value;
    }

    private function netForGross(string $gross, string $rate): string
    {
        if ($rate === '0.00') { return $gross; }
        $floor = bcdiv(bcmul($gross, '100', 6), bcadd('100', $rate, 2), 2);
        foreach ([$floor, bcadd($floor, '0.01', 2)] as $net) {
            $vat = bcadd(bcdiv(bcmul($net, $rate, 4), '100', 6), '0.005', 2);
            if (bcadd($net, $vat, 2) === $gross) { return $net; }
        }
        throw new InvalidArgumentException('Discount requires a supported category-rounding allocation; payable was not changed.');
    }
}

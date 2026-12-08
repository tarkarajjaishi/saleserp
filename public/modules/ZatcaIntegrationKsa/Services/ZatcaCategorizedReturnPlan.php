<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Item-only credit candidate. History must come from locked persisted returns. */
class ZatcaCategorizedReturnPlan
{
    public function calculate(array $originalPlan, array $requests, array $history = []): array
    {
        $pricing = new ZatcaCategorizedPricingPlan;
        $originalPlan = match ($originalPlan['version'] ?? null) {
            3 => $pricing->restore($originalPlan),
            4 => (new ZatcaCategorizedChargePricingPlan)->restore($originalPlan),
            default => throw new InvalidArgumentException('Categorized credit requires a frozen categorized invoice.'),
        };
        $originals = array_column($originalPlan['original_lines'], null, 'source_line_id');
        $allocations = array_column($originalPlan['line_allocations'], null, 'source_line_id');
        $math = new ZatcaInvoiceArithmetic;
        $allocator = new ZatcaAmountAllocator;
        $normalizedHistory = $selected = [];
        foreach ($history as $id => $entry) {
            if (!isset($originals[$id]) || !is_array($entry) || array_diff(array_keys($entry), ['qty', 'tax', 'total'])) {
                throw new InvalidArgumentException('Credit history requires an original categorized item only.');
            }
            $qty = $math->decimal($entry['qty'] ?? null, 6);
            $vat = $math->decimal($entry['tax'] ?? null);
            $gross = $math->decimal($entry['total'] ?? null);
            if (bccomp($qty, $originals[$id]['quantity'], 6) > 0 || bccomp($vat, $gross, 2) > 0) {
                throw new InvalidArgumentException('History exceeds the original quantity or has invalid tax.');
            }
            foreach (['remaining_taxable' => bcsub($gross, $vat, 2), 'remaining_vat' => $vat] as $field => $actual) {
                $expected = $qty === '0.000000' ? '0.00'
                    : $allocator->returnShare($allocations[$id][$field], $originals[$id]['quantity'], '0', $qty, '0');
                if ($expected !== $actual) { throw new InvalidArgumentException('Credit history differs from the original discounted entitlement.'); }
            }
            $normalizedHistory[$id] = ['qty' => $qty, 'tax' => $vat, 'total' => $gross];
        }
        if (!array_is_list($requests) || $requests === []) { throw new InvalidArgumentException('Select original categorized items.'); }
        foreach ($requests as $request) {
            if (!is_array($request) || array_diff(array_keys($request), ['source_line_id', 'quantity'])) {
                throw new InvalidArgumentException('A return may select identity and quantity only, not tax or refund amounts.');
            }
            $id = $request['source_line_id'] ?? null;
            if ((!is_int($id) && !is_string($id)) || !isset($originals[$id]) || isset($selected[$id])) {
                throw new InvalidArgumentException('Distinct original item identities are required.');
            }
            $qty = $math->decimal($request['quantity'] ?? null, 6);
            if (bccomp($qty, '0', 6) <= 0) { throw new InvalidArgumentException('Return quantity must be positive.'); }
            $selected[$id] = ['source_line_id' => (string) $id, 'quantity' => $qty];
        }
        ksort($selected, SORT_STRING);
        ksort($normalizedHistory, SORT_STRING);
        $after = $normalizedHistory;
        $lines = $cumulative = [];
        foreach ($selected as $id => $request) {
            $old = $normalizedHistory[$id] ?? ['qty' => '0.000000', 'tax' => '0.00', 'total' => '0.00'];
            $original = $originals[$id];
            $qty = $request['quantity'];
            $net = $allocator->returnShare($allocations[$id]['remaining_taxable'], $original['quantity'], $old['qty'], $qty, bcsub($old['total'], $old['tax'], 2));
            $vat = $allocator->returnShare($allocations[$id]['remaining_vat'], $original['quantity'], $old['qty'], $qty, $old['tax']);
            $gross = bcadd($net, $vat, 2);
            $lines[] = array_replace($original, ['quantity' => $qty, 'unit_price' => $pricing->unitPrice($net, $qty),
                'taxable_amount' => $net, 'vat_amount' => $vat, 'line_total' => $gross]);
            $after[$id] = ['qty' => bcadd($old['qty'], $qty, 6), 'tax' => bcadd($old['tax'], $vat, 2), 'total' => bcadd($old['total'], $gross, 2)];
            $cumulative[] = ['source_line_id' => (string) $id] + $after[$id];
        }
        $remaining = [];
        foreach ($originals as $id => $original) {
            $used = $after[$id] ?? ['qty' => '0.000000', 'tax' => '0.00', 'total' => '0.00'];
            $qty = bcsub($original['quantity'], $used['qty'], 6);
            $net = bcsub($allocations[$id]['remaining_taxable'], bcsub($used['total'], $used['tax'], 2), 2);
            $vat = bcsub($allocations[$id]['remaining_vat'], $used['tax'], 2);
            if ($qty === '0.000000') {
                if ($net !== '0.00' || $vat !== '0.00') { throw new InvalidArgumentException('Completed categorized return leaves a balance.'); }
                continue;
            }
            $remaining[] = array_replace($original, ['quantity' => $qty, 'unit_price' => $pricing->unitPrice($net, $qty),
                'taxable_amount' => $net, 'vat_amount' => $vat, 'line_total' => bcadd($net, $vat, 2)]);
        }
        $pricing->assertLines($lines);
        $pricing->assertLines($remaining);
        // Reuse the category ledger without applying the original discounts twice.
        $creditPricing = $pricing->calculate($lines, []);
        $totals = $creditPricing['totals'] + [
            'taxable_total' => $creditPricing['totals']['tax_exclusive_amount'],
            'line_total' => $creditPricing['totals']['tax_inclusive_amount'],
            'grand_total' => $creditPricing['totals']['tax_inclusive_amount'],
            'order_discount' => '0.00', 'coupon_discount' => '0.00',
            'shipping_cost' => '0.00', 'service_charge' => '0.00',
        ];
        return ['version' => 3, 'scope' => 'categorized_item_credit', 'currency' => 'SAR',
            'original_pricing_digest' => hash('sha256', json_encode($pricing->canonical($originalPlan), JSON_THROW_ON_ERROR)),
            'requests' => array_values($selected), 'history' => $normalizedHistory, 'lines' => $lines,
            'totals' => $totals, 'cumulative' => $cumulative, 'remaining_lines' => $remaining];
    }

    public function restore(array $originalPlan, array $stored): array
    {
        if (($stored['version'] ?? null) !== 3 || !is_array($stored['requests'] ?? null) || !is_array($stored['history'] ?? null)) {
            throw new InvalidArgumentException('Unsupported categorized credit evidence.');
        }
        $expected = $this->calculate($originalPlan, $stored['requests'], $stored['history']);
        $pricing = new ZatcaCategorizedPricingPlan;
        if ($pricing->canonical($stored) !== $pricing->canonical($expected)) { throw new InvalidArgumentException('Categorized credit differs from its original/history.'); }
        return $expected;
    }
}

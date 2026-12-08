<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Default-off v4 sale pricing; charge-bearing credits remain unsupported. */
class ZatcaCategorizedChargePricingPlan
{
    public function calculate(array $lines, array $discounts, array $charges): array
    {
        if ($charges === [] || array_diff(array_keys($charges), array_keys(ZatcaChargePricingPlan::LABELS)) !== []
            || array_diff(array_keys($discounts), ['order_discount', 'coupon_discount']) !== []) {
            throw new InvalidArgumentException('Explicit categorized items, discounts and shipping/service charges are required.');
        }
        $math = new ZatcaInvoiceArithmetic;
        $pricing = new ZatcaCategorizedPricingPlan;
        $order = $pricing->calculate($lines, ['order_discount' => $discounts['order_discount'] ?? '0.00']);
        $orderAllocations = array_column($order['line_allocations'], null, 'source_line_id');
        $working = $identities = $normalized = $chargeOriginals = [];
        foreach ($order['original_lines'] as $line) {
            $id = (string) (count($working) + 1);
            $allocation = $orderAllocations[$line['source_line_id']];
            $identities[$id] = ['line' => $line['source_line_id']];
            $working[] = ['source_line_id' => $id, 'quantity' => $line['quantity'],
                'taxable_amount' => $allocation['remaining_taxable'], 'vat_amount' => $allocation['remaining_vat'],
                'vat_rate' => $line['vat_rate'], 'line_total' => $allocation['remaining_gross'], 'tax' => $line['tax']];
        }
        $adjustments = $order['document_adjustments'];
        $grossCharges = $netCharges = $vatCharges = '0.00';
        foreach (ZatcaChargePricingPlan::LABELS as $source => $label) {
            if (!array_key_exists($source, $charges)) { continue; }
            $input = $charges[$source];
            if (!is_array($input) || array_diff(array_keys($input), ['gross_amount', 'vat_category', 'vat_rate']) !== []
                || ($input['vat_category'] ?? null) !== 'S') {
                throw new InvalidArgumentException('This categorized candidate requires an explicit standard-rated charge mapping.');
            }
            $gross = $math->decimal($input['gross_amount'] ?? null);
            $tax = (new ZatcaTaxCategory)->normalize(['category' => 'S'], $input['vat_rate'] ?? null);
            if (bccomp($gross, '0', 2) <= 0) {
                throw new InvalidArgumentException('A fiscal charge must have a positive gross amount.');
            }
            $net = $this->netForGross($gross, $tax['rate']);
            $vat = bcsub($gross, $net, 2);
            $normalized[$source] = ['gross_amount' => $gross, 'vat_category' => 'S', 'vat_rate' => $tax['rate']];
            $chargeOriginals[$source] = ['tax' => $tax, 'taxable_amount' => $net,
                'vat_amount' => $vat, 'line_total' => $gross];
            $grossCharges = bcadd($grossCharges, $gross, 2);
            $netCharges = bcadd($netCharges, $net, 2);
            $vatCharges = bcadd($vatCharges, $vat, 2);
            $id = (string) (count($working) + 1);
            $identities[$id] = ['charge' => $source];
            $working[] = ['source_line_id' => $id, 'quantity' => '1.000000', 'taxable_amount' => $net,
                'vat_amount' => $vat, 'vat_rate' => $tax['rate'], 'line_total' => $gross, 'tax' => $tax];
            $adjustments[] = ['kind' => 'charge', 'source' => $source, 'reason' => $label, 'tax' => $tax,
                'amount' => $net, 'vat_rate' => $tax['rate'], 'gross_amount' => $gross, 'vat_amount' => $vat];
        }
        $coupon = $pricing->calculate($working, ['coupon_discount' => $discounts['coupon_discount'] ?? '0.00']);
        foreach ($coupon['document_adjustments'] as $adjustment) {
            $productShares = $chargeShares = [];
            foreach ($adjustment['line_allocations'] as $share) {
                $target = $identities[$share['source_line_id']];
                if (isset($target['line'])) {
                    $share['source_line_id'] = $target['line'];
                    $productShares[] = $share;
                } else {
                    unset($share['source_line_id']);
                    $chargeShares[] = ['source' => $target['charge']] + $share;
                }
            }
            $adjustment['line_allocations'] = $productShares;
            $adjustment['charge_allocations'] = $chargeShares;
            $adjustments[] = $adjustment;
        }
        $originals = array_column($order['original_lines'], null, 'source_line_id');
        $lineAllocations = $chargeAllocations = [];
        foreach ($coupon['line_allocations'] as $allocation) {
            $target = $identities[$allocation['source_line_id']];
            if (isset($target['line'])) {
                $source = $originals[$target['line']];
                $allocation['source_line_id'] = $target['line'];
                $allocation['net_allowance'] = bcsub($source['taxable_amount'], $allocation['remaining_taxable'], 2);
                $allocation['vat_reduction'] = bcsub($source['vat_amount'], $allocation['remaining_vat'], 2);
                $lineAllocations[] = $allocation;
            } else {
                unset($allocation['source_line_id']);
                $chargeAllocations[$target['charge']] = $chargeOriginals[$target['charge']] + $allocation;
            }
        }
        $allowanceTotal = array_reduce($adjustments, static fn ($sum, $adjustment) => $adjustment['kind'] === 'allowance'
            ? bcadd($sum, $adjustment['amount'], 2) : $sum, '0.00');
        $vatReduction = array_reduce($adjustments, static fn ($sum, $adjustment) => $adjustment['kind'] === 'allowance'
            ? bcadd($sum, $adjustment['vat_reduction'], 2) : $sum, '0.00');
        $originalVat = array_reduce($order['original_lines'], static fn ($sum, $line) => bcadd($sum, $line['vat_amount'], 2), '0.00');
        $totals = $coupon['totals'];
        $totals['line_extension_amount'] = $order['totals']['line_extension_amount'];
        $totals['allowance_total'] = $allowanceTotal;
        $totals['charge_total'] = $netCharges;
        $discountTotal = bcadd($order['inputs']['order_discount'], $coupon['inputs']['coupon_discount'], 2);
        if ($totals['tax_inclusive_amount'] !== bcsub(bcadd($order['original_gross'], $grossCharges, 2), $discountTotal, 2)
            || $totals['tax_exclusive_amount'] !== bcsub(bcadd($totals['line_extension_amount'], $netCharges, 2), $allowanceTotal, 2)
            || $totals['vat_total'] !== bcsub(bcadd($originalVat, $vatCharges, 2), $vatReduction, 2)) {
            throw new InvalidArgumentException('Categorized charge/coupon totals cannot be represented at exact VAT-cent precision.');
        }
        return ['version' => 4, 'scope' => 'categorized_item_charges', 'currency' => 'SAR',
            'original_lines' => $order['original_lines'], 'inputs' => ['order_discount' => $order['inputs']['order_discount'],
                'coupon_discount' => $coupon['inputs']['coupon_discount']], 'charge_inputs' => $normalized,
            'original_gross' => $order['original_gross'], 'gross_discount_total' => $discountTotal,
            'gross_charge_total' => $grossCharges, 'document_adjustments' => $adjustments,
            'line_allocations' => $lineAllocations, 'charge_allocations' => $chargeAllocations, 'totals' => $totals];
    }

    public function restore(array $stored): array
    {
        if (($stored['version'] ?? null) !== 4 || !is_array($stored['original_lines'] ?? null)
            || !is_array($stored['inputs'] ?? null) || !is_array($stored['charge_inputs'] ?? null)) {
            throw new InvalidArgumentException('Unsupported categorized charge pricing evidence.');
        }
        $pricing = new ZatcaCategorizedPricingPlan;
        $expected = $this->calculate($stored['original_lines'], $stored['inputs'], $stored['charge_inputs']);
        if ($pricing->canonical($stored) !== $pricing->canonical($expected)) {
            throw new InvalidArgumentException('Categorized charge pricing differs from its frozen inputs.');
        }
        return $expected;
    }

    private function netForGross(string $gross, string $rate): string
    {
        $floor = bcdiv(bcmul($gross, '100', 6), bcadd('100', $rate, 2), 2);
        foreach ([$floor, bcadd($floor, '0.01', 2)] as $net) {
            $vat = bcadd(bcdiv(bcmul($net, $rate, 4), '100', 6), '0.005', 2);
            if (bcadd($net, $vat, 2) === $gross) { return $net; }
        }
        throw new InvalidArgumentException('This gross charge cannot preserve its mapped VAT at cent precision.');
    }
}

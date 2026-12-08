<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Version 2: item order discount, gross charges, then invoice-wide coupon. */
class ZatcaChargePricingPlan
{
    public const LABELS = ['shipping_cost' => 'Shipping charge', 'service_charge' => 'Service charge'];

    public function calculate(array $lines, array $discounts, array $charges): array
    {
        if ($charges === [] || array_diff(array_keys($charges), array_keys(self::LABELS)) !== []
            || array_diff(array_keys($discounts), ['order_discount', 'coupon_discount']) !== []) {
            throw new InvalidArgumentException('Explicit shipping/service charge inputs are required.');
        }
        $math = new ZatcaInvoiceArithmetic;
        $calculator = new ZatcaGrossDiscountPlan;
        $order = $calculator->calculate($lines, ['order_discount' => $discounts['order_discount'] ?? '0.00']);
        $orderAllocations = array_column($order['line_allocations'], null, 'source_line_id');
        $working = $identity = $normalized = $chargeOriginals = [];
        foreach ($order['original_lines'] as $line) {
            $id = (string) (count($working) + 1);
            $allocation = $orderAllocations[$line['source_line_id']];
            $identity[$id] = ['line' => $line['source_line_id']];
            $working[] = ['source_line_id' => $id, 'quantity' => $line['quantity'], 'vat_rate' => $line['vat_rate'],
                'taxable_amount' => $allocation['remaining_taxable'], 'vat_amount' => $allocation['remaining_vat'],
                'line_total' => $allocation['remaining_gross']];
        }
        $adjustments = $order['document_adjustments'];
        $grossCharges = '0.00';
        foreach (self::LABELS as $field => $label) {
            if (!array_key_exists($field, $charges)) { continue; }
            $input = $charges[$field];
            if (!is_array($input) || array_diff(array_keys($input), ['gross_amount', 'vat_category', 'vat_rate']) !== []
                || ($input['vat_category'] ?? null) !== 'S') {
                throw new InvalidArgumentException('Charge VAT category must be explicitly mapped; this version supports standard-rated charges only.');
            }
            $gross = $math->decimal($input['gross_amount'] ?? null);
            $rate = $math->decimal($input['vat_rate'] ?? null);
            if (bccomp($gross, '0', 2) <= 0 || bccomp($rate, '0', 2) <= 0 || bccomp($rate, '100', 2) > 0) {
                throw new InvalidArgumentException('A charge requires positive gross amount and an explicit positive VAT rate.');
            }
            $net = $this->netForGross($gross, $rate);
            $vat = bcsub($gross, $net, 2);
            $normalized[$field] = ['gross_amount' => $gross, 'vat_category' => 'S', 'vat_rate' => $rate];
            $grossCharges = bcadd($grossCharges, $gross, 2);
            $id = (string) (count($working) + 1);
            $identity[$id] = ['charge' => $field];
            $working[] = ['source_line_id' => $id, 'quantity' => '1.000000', 'taxable_amount' => $net,
                'vat_amount' => $vat, 'vat_rate' => $rate, 'line_total' => $gross];
            $chargeOriginals[$field] = ['taxable_amount' => $net, 'vat_amount' => $vat, 'line_total' => $gross];
            $adjustments[] = ['kind' => 'charge', 'source' => $field, 'reason' => $label,
                'amount' => $net, 'vat_rate' => $rate, 'gross_amount' => $gross, 'vat_amount' => $vat];
        }
        // Reuse exact allocation/reconstruction checks. If the rounded intermediate
        // categories cannot be represented, reject; never alter the entered payable.
        $coupon = $calculator->calculate($working, ['coupon_discount' => $discounts['coupon_discount'] ?? '0.00']);
        foreach ($coupon['document_adjustments'] as $adjustment) {
            $productShares = $chargeShares = [];
            foreach ($adjustment['line_allocations'] as $share) {
                $target = $identity[$share['source_line_id']];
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
            $target = $identity[$allocation['source_line_id']];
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
        $totals = (new ZatcaAdjustmentCalculator)->calculate($order['original_lines'], $adjustments);
        $discountTotal = bcadd($order['inputs']['order_discount'], $coupon['inputs']['coupon_discount'], 2);
        $expected = bcsub(bcadd($order['original_gross'], $grossCharges, 2), $discountTotal, 2);
        if ($totals['tax_inclusive_amount'] !== $expected || $totals['vat_total'] !== $coupon['totals']['vat_total']) {
            throw new InvalidArgumentException('Charges and discounts require a supported category-rounding allocation. No payable amount was changed.');
        }
        return ['version' => 2, 'currency' => 'SAR', 'scope' => 'invoice_gross_adjustments',
            'original_lines' => $order['original_lines'],
            'inputs' => ['order_discount' => $order['inputs']['order_discount'], 'coupon_discount' => $coupon['inputs']['coupon_discount']],
            'charge_inputs' => $normalized, 'original_gross' => $order['original_gross'],
            'gross_discount_total' => $discountTotal, 'gross_charge_total' => $grossCharges,
            'document_adjustments' => $adjustments, 'line_allocations' => $lineAllocations,
            'charge_allocations' => $chargeAllocations, 'totals' => $totals];
    }

    private function netForGross(string $gross, string $rate): string
    {
        $floor = bcdiv(bcmul($gross, '100', 6), bcadd('100', $rate, 2), 2);
        foreach ([$floor, bcadd($floor, '0.01', 2)] as $net) {
            $vat = bcadd(bcdiv(bcmul($net, $rate, 4), '100', 6), '0.005', 2);
            if (bcadd($net, $vat, 2) === $gross) { return $net; }
        }
        throw new InvalidArgumentException('This gross charge requires an explicit rounding policy. No payable amount was changed.');
    }
}

<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Version-5 item credit; charged originals use only its disconnected item component. */
class ZatcaFractionalCategorizedReturnPlan
{
    public function calculate(array $originalPlan, array $requests, array $orderedHistory = []): array
    {
        return $this->calculateForPlan($originalPlan, $requests, $orderedHistory, false);
    }

    /** Offline item component for a frozen v4 charged invoice; never a standalone live credit. */
    public function calculateForChargedPlan(array $originalPlan, array $requests, array $orderedHistory = []): array
    {
        return $this->calculateForPlan($originalPlan, $requests, $orderedHistory, true);
    }

    private function calculateForPlan(array $originalPlan, array $requests, array $orderedHistory, bool $charged): array
    {
        $pricing = new ZatcaCategorizedPricingPlan;
        $originalPlan = $charged
            ? (new ZatcaCategorizedChargePricingPlan)->restore($originalPlan)
            : $pricing->restore($originalPlan);
        $originals = array_column($originalPlan['original_lines'], null, 'source_line_id');
        $allocations = array_column($originalPlan['line_allocations'], null, 'source_line_id');
        $math = new ZatcaInvoiceArithmetic;
        $history = new ZatcaFractionalCreditHistory;
        $allocator = new ZatcaFractionalCreditAllocation;
        $selected = $replayed = [];

        if (!array_is_list($requests) || $requests === []) {
            throw new InvalidArgumentException('Select original categorized items.');
        }
        foreach ($orderedHistory as $id => $credits) {
            if (!isset($originals[$id]) || !is_array($credits)) {
                throw new InvalidArgumentException('Credit history contains an unknown original item.');
            }
        }
        foreach ($originals as $id => $original) {
            $allocation = $allocations[$id];
            $replayed[$id] = $history->replay($allocation['remaining_taxable'], $allocation['remaining_vat'],
                $original['quantity'], $original['vat_rate'], $orderedHistory[$id] ?? []);
        }
        foreach ($requests as $request) {
            if (!is_array($request) || array_diff(array_keys($request), ['source_line_id', 'quantity'])) {
                throw new InvalidArgumentException('Select original item identity and quantity only.');
            }
            $id = $request['source_line_id'] ?? null;
            if ((!is_int($id) && !is_string($id)) || !isset($originals[$id]) || isset($selected[$id])) {
                throw new InvalidArgumentException('Distinct original item identities are required.');
            }
            $qty = $math->decimal($request['quantity'] ?? null, 6);
            if (bccomp($qty, '0.000000', 6) <= 0) {
                throw new InvalidArgumentException('Return quantity must be positive.');
            }
            $selected[$id] = ['source_line_id' => (string) $id, 'quantity' => $qty];
        }
        ksort($selected, SORT_STRING);
        ksort($orderedHistory, SORT_STRING);
        $lines = $remaining = $cumulative = $creditEvidence = $rounding = [];
        foreach ($originals as $id => $original) {
            $allocation = $allocations[$id];
            $prior = $replayed[$id];
            if (isset($selected[$id])) {
                $qty = $selected[$id]['quantity'];
                $result = $allocator->calculate($allocation['remaining_taxable'], $allocation['remaining_vat'],
                    $original['quantity'], $prior['net'], $prior['vat'], $prior['quantity'], $qty, $original['vat_rate']);
                $lines[] = $this->line($original, $qty, $result['net'], $result['vat'], $pricing);
                $creditEvidence[] = ['source_line_id' => (string) $id, 'quantity' => $qty] + $result;
                if ($result['rounding_adjustment'] !== '0.00') {
                    $rounding[] = ['source_line_id' => (string) $id, 'ideal_gross' => $result['ideal_gross'],
                        'gross' => $result['gross'], 'rounding_adjustment' => $result['rounding_adjustment']];
                }
                $cumulative[] = ['source_line_id' => (string) $id,
                    'qty' => bcadd($prior['quantity'], $qty, 6),
                    'tax' => bcadd($prior['vat'], $result['vat'], 2),
                    'total' => bcadd($prior['gross'], $result['gross'], 2)];
                $netLeft = $result['remaining_net'];
                $vatLeft = $result['remaining_vat'];
                $qtyLeft = bcsub($original['quantity'], bcadd($prior['quantity'], $qty, 6), 6);
            } else {
                $netLeft = $prior['remaining_net'];
                $vatLeft = $prior['remaining_vat'];
                $qtyLeft = bcsub($original['quantity'], $prior['quantity'], 6);
            }
            if ($qtyLeft === '0.000000') {
                if ($netLeft !== '0.00' || $vatLeft !== '0.00') {
                    throw new InvalidArgumentException('Completed return leaves an original item balance.');
                }
                continue;
            }
            $remaining[] = $this->line($original, $qtyLeft, $netLeft, $vatLeft, $pricing);
        }
        $pricing->assertLines($lines);
        $pricing->assertLines($remaining);
        $creditPricing = $pricing->calculate($lines, []);
        $totals = $creditPricing['totals'] + [
            'taxable_total' => $creditPricing['totals']['tax_exclusive_amount'],
            'line_total' => $creditPricing['totals']['tax_inclusive_amount'],
            'grand_total' => $creditPricing['totals']['tax_inclusive_amount'],
            'order_discount' => '0.00', 'coupon_discount' => '0.00',
            'shipping_cost' => '0.00', 'service_charge' => '0.00',
        ];
        return ['version' => 5, 'scope' => $charged
                ? 'fractional_categorized_charged_item_component_candidate'
                : 'fractional_categorized_item_credit_candidate', 'currency' => 'SAR',
            'original_pricing_digest' => hash('sha256', json_encode($pricing->canonical($originalPlan), JSON_THROW_ON_ERROR)),
            'requests' => array_values($selected), 'ordered_history' => $orderedHistory,
            'credit_evidence' => $creditEvidence, 'rounding_adjustments' => $rounding,
            'lines' => $lines, 'totals' => $totals, 'cumulative' => $cumulative,
            'remaining_lines' => $remaining];
    }

    public function restore(array $originalPlan, array $stored): array
    {
        if (($stored['version'] ?? null) !== 5 || !is_array($stored['requests'] ?? null)
            || !is_array($stored['ordered_history'] ?? null)) {
            throw new InvalidArgumentException('Unsupported fractional credit evidence.');
        }
        $expected = $this->calculate($originalPlan, $stored['requests'], $stored['ordered_history']);
        $pricing = new ZatcaCategorizedPricingPlan;
        if ($pricing->canonical($stored) !== $pricing->canonical($expected)) {
            throw new InvalidArgumentException('Fractional credit differs from its original ordered history.');
        }
        return $expected;
    }

    private function line(array $original, string $quantity, string $net, string $vat,
        ZatcaCategorizedPricingPlan $pricing): array
    {
        return array_replace($original, ['quantity' => $quantity,
            'unit_price' => $pricing->unitPrice($net, $quantity),
            'taxable_amount' => $net, 'vat_amount' => $vat,
            'line_total' => bcadd($net, $vat, 2)]);
    }
}

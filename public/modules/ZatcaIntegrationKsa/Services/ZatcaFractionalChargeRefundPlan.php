<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Offline, ordered charge-credit candidate; it does not authorize a return or create a fiscal document. */
class ZatcaFractionalChargeRefundPlan
{
    public function calculate(array $originalSnapshot, array $requests, array $orderedHistory = []): array
    {
        $original = (new ZatcaSnapshotPricing)->validate($originalSnapshot, 'invoice');
        if (($original['version'] ?? null) !== 4) {
            throw new InvalidArgumentException('Fractional charge credits require a frozen version 4 invoice.');
        }
        $allocations = $original['charge_allocations'];
        if (array_diff(array_keys($requests), array_keys($allocations)) !== []
            || array_diff(array_keys($allocations), array_keys($requests)) !== []
            || array_diff(array_keys($orderedHistory), array_keys($allocations)) !== []) {
            throw new InvalidArgumentException('Every original charge needs an explicit requested gross amount and no unknown charge is allowed.');
        }

        $history = new ZatcaFractionalChargeHistory;
        $allocator = new ZatcaFractionalChargeAllocation;
        $math = new ZatcaInvoiceArithmetic;
        $normalized = $prior = $evidence = $charges = $cumulative = $remaining = $rounding = [];
        $totals = ['net_amount' => '0.00', 'vat_amount' => '0.00', 'gross_amount' => '0.00'];
        foreach ($allocations as $source => $allocation) {
            $rate = $original['charge_inputs'][$source]['vat_rate'];
            $credits = $orderedHistory[$source] ?? [];
            if (!is_array($credits)) {
                throw new InvalidArgumentException('Ordered charge history must be an array for every charge.');
            }
            $net = $allocation['remaining_taxable'];
            $vat = $allocation['remaining_vat'];
            $prior[$source] = $history->replay($net, $vat, $rate, $credits);
            if (!is_string($requests[$source]) && !is_int($requests[$source])) {
                throw new InvalidArgumentException('Charge refund money must be an exact decimal, not an approximate value.');
            }
            $requested = $math->decimal($requests[$source]);
            $result = $allocator->calculate($net, $vat, $prior[$source]['net'],
                $prior[$source]['vat'], $requested, $rate);
            $originalGross = bcadd($net, $vat, 2);
            $requestedSoFar = array_reduce($credits, static fn (string $sum, array $credit): string =>
                bcadd($sum, $credit['requested_gross'], 2), '0.00');
            if (bcadd($requestedSoFar, $requested, 2) === $originalGross
                && bcadd($result['remaining_net'], $result['remaining_vat'], 2) !== '0.00') {
                throw new InvalidArgumentException('Requested final charge shares leave an uncredited balance after rounding. Review an explicit final amount.');
            }
            $normalized[$source] = $requested;
            $evidence[$source] = $result;
            $cumulative[$source] = ['net_amount' => bcadd($prior[$source]['net'], $result['net'], 2),
                'vat_amount' => bcadd($prior[$source]['vat'], $result['vat'], 2),
                'gross_amount' => bcadd($prior[$source]['gross'], $result['gross'], 2)];
            $remaining[$source] = ['net_amount' => $result['remaining_net'],
                'vat_amount' => $result['remaining_vat'],
                'gross_amount' => bcadd($result['remaining_net'], $result['remaining_vat'], 2)];
            $totals['net_amount'] = bcadd($totals['net_amount'], $result['net'], 2);
            $totals['vat_amount'] = bcadd($totals['vat_amount'], $result['vat'], 2);
            $totals['gross_amount'] = bcadd($totals['gross_amount'], $result['gross'], 2);
            if ($result['gross'] !== '0.00') {
                $charges[] = ['source' => $source, 'reason' => ZatcaChargePricingPlan::LABELS[$source].' refund',
                    'vat_category' => 'S', 'vat_rate' => $rate,
                    'net_amount' => $result['net'], 'vat_amount' => $result['vat'],
                    'gross_amount' => $result['gross']];
            }
            if ($result['rounding_adjustment'] !== '0.00') {
                $rounding[] = ['source' => $source, 'requested_gross' => $requested,
                    'gross' => $result['gross'], 'rounding_adjustment' => $result['rounding_adjustment']];
            }
        }

        return ['version' => 2, 'scope' => 'fractional_charge_credit_candidate', 'currency' => 'SAR',
            'original_pricing_digest' => hash('sha256', json_encode($this->canonical($original), JSON_THROW_ON_ERROR)),
            'requests' => $normalized, 'ordered_history' => $orderedHistory,
            'credit_evidence' => $evidence, 'rounding_adjustments' => $rounding,
            'charges' => $charges, 'cumulative' => $cumulative, 'remaining' => $remaining,
            'totals' => $totals];
    }

    public function restore(array $originalSnapshot, array $stored): array
    {
        if (($stored['version'] ?? null) !== 2 || !is_array($stored['requests'] ?? null)
            || !is_array($stored['ordered_history'] ?? null)) {
            throw new InvalidArgumentException('Unsupported fractional charge credit evidence.');
        }
        $expected = $this->calculate($originalSnapshot, $stored['requests'], $stored['ordered_history']);
        if ($this->canonical($stored) !== $this->canonical($expected)) {
            throw new InvalidArgumentException('Fractional charge credit differs from its frozen original or ordered history.');
        }
        return $expected;
    }

    private function canonical(array $value): array
    {
        if (!array_is_list($value)) { ksort($value, SORT_STRING); }
        foreach ($value as $key => $item) {
            if (is_array($item)) { $value[$key] = $this->canonical($item); }
        }
        return $value;
    }
}

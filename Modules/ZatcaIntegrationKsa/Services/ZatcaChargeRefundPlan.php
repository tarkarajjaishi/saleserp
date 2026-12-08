<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/**
 * Charge-credit arithmetic, not permission to refund or a live return adapter.
 * Requests explicitly select gross money for every original charge (zero = keep).
 * History must be reconstructed from locked persisted credits, including pending
 * submissions. Never accept it from the browser or infer it from returned stock.
 */
class ZatcaChargeRefundPlan
{
    public function calculate(array $snapshot, array $requests, array $history = []): array
    {
        $plan = (new ZatcaSnapshotPricing)->validate($snapshot, 'invoice');
        if (!in_array($plan['version'] ?? null, [2, 4], true)) {
            throw new InvalidArgumentException('Charge refunds require an original frozen charge pricing plan.');
        }
        $originals = $plan['charge_allocations'];
        if (array_diff(array_keys($requests), array_keys($originals)) !== []
            || array_diff(array_keys($originals), array_keys($requests)) !== []
            || array_diff(array_keys($history), array_keys($originals)) !== []) {
            throw new InvalidArgumentException('Explicitly select a refund amount, including zero, for every original charge; unknown charges are not permitted.');
        }
        $normalized = $prior = $charges = $cumulative = $remaining = [];
        $totals = ['net_amount' => '0.00', 'vat_amount' => '0.00', 'gross_amount' => '0.00'];
        foreach ($originals as $source => $original) {
            $rate = $plan['charge_inputs'][$source]['vat_rate'];
            // Coupon reductions belong to their original item/charge buckets.
            // Never credit the pre-coupon charge or repeat the coupon allowance.
            $limit = ['net_amount' => $original['remaining_taxable'],
                'vat_amount' => $original['remaining_vat'], 'gross_amount' => $original['remaining_gross']];
            $this->assertAmounts($limit, $rate);
            $used = array_key_exists($source, $history) ? $history[$source] : array_fill_keys(array_keys($totals), '0.00');
            if (!is_array($used) || count($used) !== 3 || array_diff(array_keys($used), array_keys($totals)) !== []) {
                throw new InvalidArgumentException('Charge refund history must contain exact net, VAT and gross amounts.');
            }
            foreach ($totals as $field => $_) {
                $used[$field] = $this->money($used[$field]);
                if (bccomp($used[$field], $limit[$field], 2) > 0) {
                    throw new InvalidArgumentException('Stored charge credits exceed the original discounted entitlement.');
                }
            }
            $this->assertAmounts($used, $rate);
            $gross = $this->money($requests[$source]);
            if (bccomp(bcadd($used['gross_amount'], $gross, 2), $limit['gross_amount'], 2) > 0) {
                throw new InvalidArgumentException('The requested charge refund exceeds its uncredited original amount.');
            }
            $amounts = $this->amountsForGross($gross, $rate);
            $after = $balance = [];
            foreach ($totals as $field => $_) {
                $after[$field] = bcadd($used[$field], $amounts[$field], 2);
                if (bccomp($after[$field], $limit[$field], 2) > 0) {
                    throw new InvalidArgumentException('This charge split exceeds the remaining net or VAT entitlement.');
                }
                $balance[$field] = bcsub($limit[$field], $after[$field], 2);
                $totals[$field] = bcadd($totals[$field], $amounts[$field], 2);
            }
            // A valid current refund must not strand an uncreditable VAT cent.
            $this->assertAmounts($after, $rate);
            $this->assertAmounts($balance, $rate);
            $normalized[$source] = $gross;
            $prior[$source] = $used;
            $cumulative[$source] = $after;
            $remaining[$source] = $balance;
            if ($gross !== '0.00') {
                $charges[] = ['source' => $source, 'reason' => ZatcaChargePricingPlan::LABELS[$source].' refund',
                    'vat_category' => 'S', 'vat_rate' => $rate] + $amounts;
            }
        }
        return ['version' => 1, 'currency' => 'SAR',
            'original_pricing_digest' => hash('sha256', json_encode($this->canonical($plan), JSON_THROW_ON_ERROR)),
            'requests' => $normalized, 'history' => $prior, 'charges' => $charges,
            'cumulative' => $cumulative, 'remaining' => $remaining, 'totals' => $totals];
    }

    public function restore(array $snapshot, array $stored): array
    {
        if (($stored['version'] ?? null) !== 1 || !is_array($stored['requests'] ?? null) || !is_array($stored['history'] ?? null)) {
            throw new InvalidArgumentException('Unsupported or incomplete charge refund plan.');
        }
        $expected = $this->calculate($snapshot, $stored['requests'], $stored['history']);
        if ($this->canonical($expected) !== $this->canonical($stored)) {
            throw new InvalidArgumentException('Charge refund plan differs from its frozen original, request or history.');
        }
        return $expected;
    }

    /** Final category check with actual credit item lines; no artificial stock lines. */
    public function combinedTotals(array $snapshot, array $stored, array $itemLines): array
    {
        if (((new ZatcaSnapshotPricing)->validate($snapshot, 'invoice')['version'] ?? null) !== 2) {
            throw new InvalidArgumentException('The legacy combined charge credit totals require a version 2 original.');
        }
        $result = $this->restore($snapshot, $stored);
        $math = new ZatcaInvoiceArithmetic;
        $gross = $vat = '0.00';
        foreach ($itemLines as $line) {
            $gross = bcadd($gross, $math->decimal($line['line_total'] ?? null), 2);
            $vat = bcadd($vat, $math->decimal($line['vat_amount'] ?? null), 2);
        }
        // Charge-only credit notes need their own operational workflow; do not
        // invent an item to satisfy the invoice schema here.
        $math->assertUnadjusted($itemLines, $gross, $vat);
        $adjustments = array_map(static fn (array $charge): array => [
            'kind' => 'charge', 'source' => $charge['source'], 'reason' => $charge['reason'],
            'amount' => $charge['net_amount'], 'vat_rate' => $charge['vat_rate'],
        ], $result['charges']);
        $totals = (new ZatcaAdjustmentCalculator)->calculate($itemLines, $adjustments);
        if ($totals['tax_inclusive_amount'] !== bcadd($gross, $result['totals']['gross_amount'], 2)
            || $totals['vat_total'] !== bcadd($vat, $result['totals']['vat_amount'], 2)) {
            throw new InvalidArgumentException('The combined item and charge credit needs a supported category-rounding allocation.');
        }
        return $totals;
    }

    private function money(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException('Charge refund amounts must be decimal strings, not approximate values.');
        }
        return (new ZatcaInvoiceArithmetic)->decimal($value);
    }

    private function amountsForGross(string $gross, string $rate): array
    {
        $floor = bcdiv(bcmul($gross, '100', 6), bcadd('100', $rate, 2), 2);
        foreach ([$floor, bcadd($floor, '0.01', 2)] as $net) {
            $vat = bcadd(bcdiv(bcmul($net, $rate, 4), '100', 6), '0.005', 2);
            if (bcadd($net, $vat, 2) === $gross) {
                return ['net_amount' => $net, 'vat_amount' => $vat, 'gross_amount' => $gross];
            }
        }
        throw new InvalidArgumentException('This gross charge refund cannot preserve the selected amount and original VAT rate.');
    }

    private function assertAmounts(array $amounts, string $rate): void
    {
        if ($this->canonical($amounts) !== $this->canonical($this->amountsForGross($amounts['gross_amount'], $rate))) {
            throw new InvalidArgumentException('Charge credit history or remaining balance cannot preserve original VAT rounding.');
        }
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

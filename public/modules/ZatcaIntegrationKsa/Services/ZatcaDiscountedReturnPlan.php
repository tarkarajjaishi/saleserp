<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/**
 * Discounted credit arithmetic only; not an authorization to refund or save.
 * History must come from locked persisted returns, including pending documents.
 * Live return guards remain until UI, storage and accounting use this contract.
 */
class ZatcaDiscountedReturnPlan
{
    public function calculate(array $snapshot, array $requests, array $creditedByLine = []): array
    {
        $plan = (new ZatcaSnapshotPricing)->validate($snapshot, 'invoice');
        if ($plan === null) {
            throw new InvalidArgumentException('Discounted returns require the original frozen pricing plan.');
        }
        if (($plan['version'] ?? null) === 2) {
            throw new InvalidArgumentException('Returns for charge-bearing invoices require explicit charge refund allocation. No refund may be inferred.');
        }
        if (in_array($plan['version'] ?? null, [3, 4], true)) {
            throw new InvalidArgumentException('Categorized credits require their versioned return adapter and locked original history.');
        }
        return $this->calculateItems($snapshot, $plan, $requests, $creditedByLine);
    }

    /** Explicit charge-credit entry; the store must supply complete locked history. */
    public function calculateWithCharges(array $snapshot, array $requests, array $chargeRequests,
        array $creditedByLine = [], array $creditedCharges = []): array
    {
        $pricing = (new ZatcaSnapshotPricing)->validate($snapshot, 'invoice');
        if (($pricing['version'] ?? null) !== 2) {
            throw new InvalidArgumentException('Explicit charge returns require an original charge pricing plan.');
        }
        $items = $this->calculateItems($snapshot, $pricing, $requests, $creditedByLine);
        $calculator = new ZatcaChargeRefundPlan;
        $charges = $calculator->calculate($snapshot, $chargeRequests, $creditedCharges);
        $combined = $calculator->combinedTotals($snapshot, $charges, $items['lines']);
        $this->assertChargedRemainder($pricing, $items, $charges);
        $items['version'] = 2;
        $items['charge_refund_plan'] = $charges;
        $items['document_adjustments'] = array_map(static fn (array $charge): array => [
            'kind' => 'charge', 'source' => $charge['source'], 'reason' => $charge['reason'],
            'amount' => $charge['net_amount'], 'vat_rate' => $charge['vat_rate'],
            'gross_amount' => $charge['gross_amount'], 'vat_amount' => $charge['vat_amount'],
        ], $charges['charges']);
        $items['totals']['taxable_total'] = $combined['tax_exclusive_amount'];
        $items['totals']['vat_total'] = $combined['vat_total'];
        $items['totals']['grand_total'] = $combined['tax_inclusive_amount'];
        foreach (ZatcaChargePricingPlan::LABELS as $source => $_) {
            $items['totals'][$source] = $charges['requests'][$source] ?? '0.00';
        }
        return $items;
    }

    private function assertChargedRemainder(array $pricing, array $items, array $charges): void
    {
        $history = $items['history'];
        foreach ($items['cumulative'] as $used) { $history[$used['source_line_id']] = $used; }
        $originals = array_column($pricing['original_lines'], null, 'source_line_id');
        $groups = [];
        $add = static function (string $rate, string $net, string $tax) use (&$groups): void {
            $groups[$rate] ??= ['net' => '0.00', 'tax' => '0.00'];
            $groups[$rate]['net'] = bcadd($groups[$rate]['net'], $net, 2);
            $groups[$rate]['tax'] = bcadd($groups[$rate]['tax'], $tax, 2);
        };
        foreach ($pricing['line_allocations'] as $allocation) {
            $id = $allocation['source_line_id'];
            $used = $history[$id] ?? ['total' => '0.00', 'tax' => '0.00'];
            $add($originals[$id]['vat_rate'], bcsub($allocation['remaining_taxable'], bcsub($used['total'], $used['tax'], 2), 2),
                bcsub($allocation['remaining_vat'], $used['tax'], 2));
        }
        foreach ($charges['remaining'] as $source => $remaining) {
            $add($pricing['charge_inputs'][$source]['vat_rate'], $remaining['net_amount'], $remaining['vat_amount']);
        }
        foreach ($groups as $rate => $remaining) {
            $tax = bcadd(bcdiv(bcmul($remaining['net'], (string) $rate, 4), '100', 6), '0.005', 2);
            if ($tax !== $remaining['tax']) {
                throw new InvalidArgumentException('This item and charge split leaves an unsupported remaining VAT/category balance. No refund may be inferred.');
            }
        }
    }

    private function calculateItems(array $snapshot, array $plan, array $requests, array $creditedByLine): array
    {
        $arithmetic = new ZatcaInvoiceArithmetic;
        $allocator = new ZatcaAmountAllocator;
        $originals = array_column($plan['original_lines'], null, 'source_line_id');
        $details = array_column($snapshot['lines'], null, 'source_line_id');
        $allocations = array_column($plan['line_allocations'], null, 'source_line_id');
        $history = [];
        foreach ($creditedByLine as $id => $entry) {
            if (! isset($originals[$id]) || ! is_array($entry)
                || array_diff(array_keys($entry), ['qty', 'tax', 'total']) !== []) {
                throw new InvalidArgumentException('Return history must identify original pricing-plan lines only.');
            }
            $qty = $arithmetic->decimal($entry['qty'] ?? null, 6);
            $tax = $arithmetic->decimal($entry['tax'] ?? null);
            $gross = $arithmetic->decimal($entry['total'] ?? null);
            if (bccomp($qty, $originals[$id]['quantity'], 6) > 0 || bccomp($tax, $gross, 2) > 0) {
                throw new InvalidArgumentException('Stored return history exceeds original quantity or has invalid VAT.');
            }
            $base = bcsub($gross, $tax, 2);
            // Every result of this contract has the same cumulative entitlement,
            // independent of how the previous quantities were split over returns.
            foreach (['remaining_taxable' => $base, 'remaining_vat' => $tax] as $field => $actual) {
                $expected = bccomp($qty, '0', 6) === 0 ? '0.00' : $allocator->returnShare(
                    $allocations[$id][$field], $originals[$id]['quantity'], '0', $qty, '0'
                );
                if ($actual !== $expected) {
                    throw new InvalidArgumentException('Stored return history does not match the discounted cumulative entitlement. Review it before another credit.');
                }
            }
            $history[$id] = ['qty' => $qty, 'tax' => $tax, 'total' => $gross];
        }
        if (! array_is_list($requests) || $requests === []) {
            throw new InvalidArgumentException('Select at least one original line for this return.');
        }
        $selected = [];
        foreach ($requests as $request) {
            if (! is_array($request) || array_diff(array_keys($request), ['source_line_id', 'quantity']) !== []) {
                throw new InvalidArgumentException('Return requests accept source identity and quantity only, not prices or refund amounts.');
            }
            $id = $request['source_line_id'] ?? null;
            if ((! is_int($id) && ! is_string($id)) || ! preg_match('/^[1-9][0-9]{0,17}$/D', (string) $id)
                || ! isset($originals[$id]) || isset($selected[$id])) {
                throw new InvalidArgumentException('Distinct original pricing-plan line IDs are required.');
            }
            $qty = $arithmetic->decimal($request['quantity'] ?? null, 6);
            if (bccomp($qty, '0', 6) <= 0) {
                throw new InvalidArgumentException('Return quantities must be positive.');
            }
            $selected[$id] = ['source_line_id' => (string) $id, 'quantity' => $qty];
        }
        ksort($selected, SORT_STRING);
        ksort($history, SORT_STRING);
        $lines = $cumulative = [];
        $grossTotal = $vatTotal = $netTotal = '0.00';
        foreach ($selected as $id => $request) {
            $original = $originals[$id];
            $balance = $allocations[$id];
            $previous = $history[$id] ?? ['qty' => '0.000000', 'tax' => '0.00', 'total' => '0.00'];
            $qty = $request['quantity'];
            $net = $allocator->returnShare($balance['remaining_taxable'], $original['quantity'],
                $previous['qty'], $qty, bcsub($previous['total'], $previous['tax'], 2));
            $vat = $allocator->returnShare($balance['remaining_vat'], $original['quantity'],
                $previous['qty'], $qty, $previous['tax']);
            $gross = bcadd($net, $vat, 2);
            $line = $details[$id];
            // These are the already-discounted credit amounts. Applying the
            // original document allowance/line discount again would double it.
            $line = array_replace($line, [
                'source_line_id' => (string) $id, 'quantity' => $qty,
                'unit_price' => $this->unitPrice($net, $qty), 'taxable_amount' => $net,
                'vat_amount' => $vat, 'vat_rate' => $original['vat_rate'], 'line_total' => $gross,
                'salepro_discount' => '0.00',
            ]);
            $lines[] = $line;
            $grossTotal = bcadd($grossTotal, $gross, 2);
            $vatTotal = bcadd($vatTotal, $vat, 2);
            $netTotal = bcadd($netTotal, $net, 2);
            $cumulative[] = ['source_line_id' => (string) $id,
                'qty' => bcadd($previous['qty'], $qty, 6), 'tax' => bcadd($previous['tax'], $vat, 2),
                'total' => bcadd($previous['total'], $gross, 2)];
        }
        try {
            $arithmetic->assertUnadjusted($lines, $grossTotal, $vatTotal);
            // Do not permit a credit that would strand an unreturnable final
            // VAT cent. The complete uncredited remainder must also reconcile.
            $after = $history;
            foreach ($cumulative as $entry) {
                $after[$entry['source_line_id']] = $entry;
            }
            $remainingLines = [];
            $remainingGross = $remainingVat = '0.00';
            foreach ($originals as $id => $original) {
                $used = $after[$id] ?? ['qty' => '0', 'tax' => '0.00', 'total' => '0.00'];
                $qty = bcsub($original['quantity'], $used['qty'], 6);
                $tax = bcsub($allocations[$id]['remaining_vat'], $used['tax'], 2);
                $gross = bcsub($allocations[$id]['remaining_gross'], $used['total'], 2);
                if (bccomp($qty, '0', 6) === 0) {
                    if (bccomp($gross, '0', 2) !== 0 || bccomp($tax, '0', 2) !== 0) {
                        throw new InvalidArgumentException('Completed return leaves a monetary balance.');
                    }
                    continue;
                }
                $net = bcsub($gross, $tax, 2);
                $remainingLines[] = ['quantity' => $qty, 'unit_price' => $this->unitPrice($net, $qty),
                    'taxable_amount' => $net, 'vat_amount' => $tax, 'line_total' => $gross, 'vat_rate' => $original['vat_rate']];
                $remainingGross = bcadd($remainingGross, $gross, 2);
                $remainingVat = bcadd($remainingVat, $tax, 2);
            }
            if ($remainingLines !== []) {
                $arithmetic->assertUnadjusted($remainingLines, $remainingGross, $remainingVat);
            }
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('This discounted return needs a supported VAT/category rounding allocation; no refund may be inferred. '.$exception->getMessage(), 0, $exception);
        }
        return ['version' => 1, 'currency' => 'SAR',
            // A consistency fingerprint, not a signature or tamper-proof ledger.
            'original_pricing_digest' => hash('sha256', json_encode($this->canonical($plan), JSON_THROW_ON_ERROR)),
            'requests' => array_values($selected), 'history' => $history, 'lines' => $lines,
            'totals' => ['taxable_total' => $netTotal, 'line_total' => $grossTotal,
                'vat_total' => $vatTotal, 'grand_total' => $grossTotal,
                'order_discount' => '0.00', 'coupon_discount' => '0.00', 'shipping_cost' => '0.00', 'service_charge' => '0.00'],
            'cumulative' => $cumulative];
    }

    public function restore(array $snapshot, array $stored): array
    {
        if (!in_array($stored['version'] ?? null, [1, 2], true) || ! is_array($stored['requests'] ?? null) || ! is_array($stored['history'] ?? null)) {
            throw new InvalidArgumentException('Unsupported or incomplete discounted return plan.');
        }
        if ($stored['version'] === 2) {
            if (!is_array($stored['charge_refund_plan'] ?? null)) {
                throw new InvalidArgumentException('Explicit charge return plan is missing.');
            }
            $charges = (new ZatcaChargeRefundPlan)->restore($snapshot, $stored['charge_refund_plan']);
            $expected = $this->calculateWithCharges($snapshot, $stored['requests'], $charges['requests'], $stored['history'], $charges['history']);
        } else {
            $expected = $this->calculate($snapshot, $stored['requests'], $stored['history']);
        }
        if ($this->canonical($stored) !== $this->canonical($expected)) {
            throw new InvalidArgumentException('Discounted return plan differs from its frozen original, quantities or history.');
        }
        return $expected;
    }

    private function unitPrice(string $net, string $qty): string
    {
        // Round the rational net / quantity to six decimals without float loss.
        $numerator = bcmul(bcmul($net, '100', 0), '10000000000', 0);
        $denominator = bcmul($qty, '1000000', 0);
        $units = bcdiv($numerator, $denominator, 0);
        if (bccomp(bcmul(bcmod($numerator, $denominator, 0), '2', 0), $denominator, 0) >= 0) {
            $units = bcadd($units, '1', 0);
        }
        return bcdiv($units, '1000000', 6);
    }

    private function canonical(array $value): array
    {
        if (! array_is_list($value)) { ksort($value, SORT_STRING); }
        foreach ($value as $key => $item) {
            if (is_array($item)) { $value[$key] = $this->canonical($item); }
        }
        return $value;
    }
}

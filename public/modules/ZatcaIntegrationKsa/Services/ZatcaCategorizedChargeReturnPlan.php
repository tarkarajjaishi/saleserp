<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Offline combined credit candidate. Persistence and refund remain closed. */
class ZatcaCategorizedChargeReturnPlan
{
    public function calculate(array $originalSnapshot, array $requests, array $chargeRequests,
        array $itemHistory = [], array $chargeHistory = []): array
    {
        $original = (new ZatcaSnapshotPricing)->validate($originalSnapshot, 'invoice');
        if (($original['version'] ?? null) !== 4) {
            throw new InvalidArgumentException('A combined categorized credit requires a frozen version 4 invoice.');
        }
        try {
            $items = (new ZatcaCategorizedReturnPlan)->calculate($original, $requests, $itemHistory);
        } catch (InvalidArgumentException $error) {
            if (str_contains($error->getMessage(), 'inconsistent taxable amount')) {
                throw new InvalidArgumentException('This partial return cannot preserve the original VAT at halala precision. No credit was saved; contact support.', 0, $error);
            }
            throw $error;
        }
        $charges = (new ZatcaChargeRefundPlan)->calculate($originalSnapshot, $chargeRequests, $chargeHistory);
        $creditInputs = [];
        foreach ($charges['charges'] as $charge) {
            $source = $charge['source'];
            $creditInputs[$source] = ['gross_amount' => $charge['gross_amount'], 'vat_category' => 'S',
                'vat_rate' => $original['charge_inputs'][$source]['vat_rate']];
        }
        $creditPricing = $creditInputs === []
            ? (new ZatcaCategorizedPricingPlan)->calculate($items['lines'], [])
            : (new ZatcaCategorizedChargePricingPlan)->calculate($items['lines'], [], $creditInputs);
        foreach ($charges['charges'] as $charge) {
            $allocation = $creditPricing['charge_allocations'][$charge['source']] ?? null;
            if (!$allocation || $allocation['remaining_taxable'] !== $charge['net_amount']
                || $allocation['remaining_vat'] !== $charge['vat_amount']
                || $allocation['remaining_gross'] !== $charge['gross_amount']) {
                throw new InvalidArgumentException('Categorized charge credit cannot preserve its frozen VAT split.');
            }
        }
        $this->assertRemainingCategories($items['remaining_lines'], $charges['remaining'], $original);
        (new ZatcaCategorizedDocumentRules)->assertSupported($creditPricing);
        $totals = $creditPricing['totals'] + ['order_discount' => '0.00', 'coupon_discount' => '0.00'];
        $totals['taxable_total'] = $totals['tax_exclusive_amount'];
        $totals['line_total'] = $totals['tax_inclusive_amount'];
        $totals['grand_total'] = $totals['tax_inclusive_amount'];
        foreach (ZatcaChargePricingPlan::LABELS as $source => $_) {
            $totals[$source] = $charges['requests'][$source] ?? '0.00';
        }
        return ['version' => 4, 'scope' => 'categorized_item_charge_credit', 'currency' => 'SAR',
            'original_pricing_digest' => $items['original_pricing_digest'],
            'requests' => $items['requests'], 'history' => $items['history'],
            'lines' => $items['lines'], 'cumulative' => $items['cumulative'],
            'remaining_lines' => $items['remaining_lines'], 'charge_refund_plan' => $charges,
            'document_adjustments' => $creditPricing['document_adjustments'], 'totals' => $totals];
    }

    public function restore(array $originalSnapshot, array $stored): array
    {
        if (($stored['version'] ?? null) !== 4 || !is_array($stored['requests'] ?? null)
            || !is_array($stored['history'] ?? null) || !is_array($stored['charge_refund_plan'] ?? null)) {
            throw new InvalidArgumentException('Unsupported categorized charge credit evidence.');
        }
        $calculator = new ZatcaCategorizedPricingPlan;
        $expected = $this->calculate($originalSnapshot, $stored['requests'],
            $stored['charge_refund_plan']['requests'] ?? [], $stored['history'],
            $stored['charge_refund_plan']['history'] ?? []);
        if ($calculator->canonical($stored) !== $calculator->canonical($expected)) {
            throw new InvalidArgumentException('Categorized charge credit differs from its frozen original or history.');
        }
        return $expected;
    }

    private function assertRemainingCategories(array $lines, array $remainingCharges, array $original): void
    {
        $groups = [];
        $add = static function (array $tax, string $net, string $vat) use (&$groups): void {
            $key = json_encode([$tax['category'], $tax['rate'],
                $tax['reason_code'] ?? null, $tax['reason_text'] ?? null], JSON_THROW_ON_ERROR);
            $groups[$key] ??= ['tax' => $tax, 'net' => '0.00', 'vat' => '0.00'];
            $groups[$key]['net'] = bcadd($groups[$key]['net'], $net, 2);
            $groups[$key]['vat'] = bcadd($groups[$key]['vat'], $vat, 2);
        };
        foreach ($lines as $line) {
            $add($line['tax'], $line['taxable_amount'], $line['vat_amount']);
        }
        foreach ($remainingCharges as $source => $amounts) {
            $add(['category' => 'S', 'rate' => $original['charge_inputs'][$source]['vat_rate']],
                $amounts['net_amount'], $amounts['vat_amount']);
        }
        foreach ($groups as $group) {
            $rate = $group['tax']['rate'];
            $expected = bcadd(bcdiv(bcmul($group['net'], $rate, 4), '100', 6), '0.005', 2);
            if ($expected !== $group['vat']) {
                throw new InvalidArgumentException('This credit leaves an unsupported categorized VAT balance.');
            }
        }
    }
}

<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Offline v6 combined item/charge candidate. No return storage, refund or XML adapter uses it. */
class ZatcaFractionalCategorizedChargeReturnPlan
{
    public function calculate(array $originalSnapshot, array $itemRequests, array $chargeRequests,
        array $itemHistory = [], array $chargeHistory = []): array
    {
        $original = (new ZatcaSnapshotPricing)->validate($originalSnapshot, 'invoice');
        if (($original['version'] ?? null) !== 4) {
            throw new InvalidArgumentException('A fractional combined credit needs a frozen v4 item/charge invoice.');
        }
        $items = (new ZatcaFractionalCategorizedReturnPlan)->calculateForChargedPlan(
            $original, $itemRequests, $itemHistory);
        $charges = (new ZatcaFractionalChargeRefundPlan)->calculate(
            $originalSnapshot, $chargeRequests, $chargeHistory);
        $creditInputs = [];
        foreach ($charges['charges'] as $charge) {
            $source = $charge['source'];
            $creditInputs[$source] = ['gross_amount' => $charge['gross_amount'],
                'vat_category' => 'S', 'vat_rate' => $original['charge_inputs'][$source]['vat_rate']];
        }
        $pricing = $creditInputs === []
            ? (new ZatcaCategorizedPricingPlan)->calculate($items['lines'], [])
            : (new ZatcaCategorizedChargePricingPlan)->calculate($items['lines'], [], $creditInputs);
        foreach ($charges['charges'] as $charge) {
            $allocation = $pricing['charge_allocations'][$charge['source']] ?? null;
            if (!$allocation || $allocation['remaining_taxable'] !== $charge['net_amount']
                || $allocation['remaining_vat'] !== $charge['vat_amount']
                || $allocation['remaining_gross'] !== $charge['gross_amount']) {
                throw new InvalidArgumentException('Fractional charge credit cannot preserve its frozen VAT split.');
            }
        }
        $currentCharges = [];
        foreach ($charges['credit_evidence'] as $source => $credit) {
            $currentCharges[$source] = ['net_amount' => $credit['net'], 'vat_amount' => $credit['vat']];
        }
        $this->assertCategoryBalances($items['lines'], $currentCharges, $original);
        (new ZatcaCategorizedDocumentRules)->assertSupported($pricing);
        $this->assertCategoryBalances($items['remaining_lines'], $charges['remaining'], $original);
        $rounding = [];
        foreach ($items['rounding_adjustments'] as $adjustment) {
            $rounding[] = ['kind' => 'item'] + $adjustment;
        }
        foreach ($charges['rounding_adjustments'] as $adjustment) {
            $rounding[] = ['kind' => 'charge'] + $adjustment;
        }
        $totals = $pricing['totals'] + ['order_discount' => '0.00', 'coupon_discount' => '0.00'];
        $totals['taxable_total'] = $totals['tax_exclusive_amount'];
        $totals['line_total'] = $totals['tax_inclusive_amount'];
        $totals['grand_total'] = $totals['tax_inclusive_amount'];
        foreach (ZatcaChargePricingPlan::LABELS as $source => $_) {
            $totals[$source] = $charges['credit_evidence'][$source]['gross'] ?? '0.00';
        }
        return ['version' => 6, 'scope' => 'fractional_categorized_item_charge_credit_candidate',
            'currency' => 'SAR', 'original_pricing_digest' => $items['original_pricing_digest'],
            'requests' => $items['requests'], 'item_ordered_history' => $items['ordered_history'],
            'item_credit_evidence' => $items['credit_evidence'],
            'charge_refund_plan' => $charges, 'rounding_adjustments' => $rounding,
            'lines' => $items['lines'], 'cumulative' => $items['cumulative'],
            'remaining_lines' => $items['remaining_lines'],
            'document_adjustments' => $pricing['document_adjustments'], 'totals' => $totals];
    }

    public function restore(array $originalSnapshot, array $stored): array
    {
        if (($stored['version'] ?? null) !== 6 || !is_array($stored['requests'] ?? null)
            || !is_array($stored['item_ordered_history'] ?? null)
            || !is_array($stored['charge_refund_plan']['requests'] ?? null)
            || !is_array($stored['charge_refund_plan']['ordered_history'] ?? null)) {
            throw new InvalidArgumentException('Unsupported fractional combined credit evidence.');
        }
        $expected = $this->calculate($originalSnapshot, $stored['requests'],
            $stored['charge_refund_plan']['requests'], $stored['item_ordered_history'],
            $stored['charge_refund_plan']['ordered_history']);
        if ($this->canonical($stored) !== $this->canonical($expected)) {
            throw new InvalidArgumentException('Fractional combined credit differs from its frozen original or history.');
        }
        return $expected;
    }

    private function assertCategoryBalances(array $lines, array $remainingCharges, array $original): void
    {
        $groups = [];
        $add = static function (array $tax, string $net, string $vat) use (&$groups): void {
            $key = json_encode([$tax['category'], $tax['rate'],
                $tax['reason_code'] ?? null, $tax['reason_text'] ?? null], JSON_THROW_ON_ERROR);
            $groups[$key] ??= ['rate' => $tax['rate'], 'net' => '0.00', 'vat' => '0.00'];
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
            $expected = bcadd(bcdiv(bcmul($group['net'], $group['rate'], 4), '100', 6), '0.005', 2);
            if ($expected !== $group['vat']) {
                throw new InvalidArgumentException('This partial credit leaves an unsupported categorized VAT balance.');
            }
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

<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Offline reconstruction of paired item and charge evidence from complete v6 plans in issue order. */
class ZatcaFractionalCategorizedChargeCreditLedger
{
    public function history(array $originalSnapshot, array $storedPlans): array
    {
        if (!array_is_list($storedPlans)) {
            throw new InvalidArgumentException('Previous combined credits must be in issue order.');
        }
        if (((new ZatcaSnapshotPricing)->validate($originalSnapshot, 'invoice')['version'] ?? null) !== 4) {
            throw new InvalidArgumentException('Combined credit history requires a frozen v4 invoice.');
        }
        $calculator = new ZatcaFractionalCategorizedChargeReturnPlan;
        $items = $charges = [];
        foreach ($storedPlans as $stored) {
            if (!is_array($stored) || ($stored['version'] ?? null) !== 6
                || !is_array($stored['item_ordered_history'] ?? null)
                || !is_array($stored['charge_refund_plan']['ordered_history'] ?? null)
                || $this->canonical($stored['item_ordered_history']) !== $this->canonical($items)
                || $this->canonical($stored['charge_refund_plan']['ordered_history']) !== $this->canonical($charges)) {
                throw new InvalidArgumentException('Combined credit omits or reorders original item/charge issue history.');
            }
            $restored = $calculator->restore($originalSnapshot, $stored);
            foreach ($restored['item_credit_evidence'] as $credit) {
                $source = $credit['source_line_id'];
                unset($credit['source_line_id']);
                $items[$source][] = $credit;
            }
            foreach ($restored['charge_refund_plan']['credit_evidence'] as $source => $credit) {
                $charges[$source][] = $credit;
            }
        }
        ksort($items, SORT_STRING);
        ksort($charges, SORT_STRING);
        return ['items' => $items, 'charges' => $charges];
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

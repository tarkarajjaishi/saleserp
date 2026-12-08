<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Offline replay of complete charge subplans; caller must supply locked plans in issue order. */
class ZatcaFractionalChargeCreditLedger
{
    public function history(array $originalSnapshot, array $storedPlans): array
    {
        if (!array_is_list($storedPlans)) {
            throw new InvalidArgumentException('Previous charge credits must be in issue order.');
        }
        $calculator = new ZatcaFractionalChargeRefundPlan;
        $history = [];
        foreach ($storedPlans as $stored) {
            if (!is_array($stored) || ($stored['version'] ?? null) !== 2
                || !is_array($stored['ordered_history'] ?? null)
                || $this->canonical($stored['ordered_history']) !== $this->canonical($history)) {
                throw new InvalidArgumentException('Charge credit omits or reorders original issue history.');
            }
            $restored = $calculator->restore($originalSnapshot, $stored);
            foreach ($restored['credit_evidence'] as $source => $credit) {
                $history[$source][] = $credit;
            }
        }
        ksort($history, SORT_STRING);
        return $history;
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

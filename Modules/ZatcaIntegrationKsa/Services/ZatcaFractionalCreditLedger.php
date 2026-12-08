<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Offline ordered-plan reconstruction; caller must supply locked persisted plans in issue order. */
class ZatcaFractionalCreditLedger
{
    public function history(array $originalPlan, array $storedPlans): array
    {
        if (!array_is_list($storedPlans)) {
            throw new InvalidArgumentException('Previous fractional credits must be in issue order.');
        }
        $calculator = new ZatcaFractionalCategorizedReturnPlan;
        $pricing = new ZatcaCategorizedPricingPlan;
        $history = [];
        foreach ($storedPlans as $stored) {
            if (!is_array($stored) || ($stored['version'] ?? null) !== 5
                || !is_array($stored['ordered_history'] ?? null)
                || $pricing->canonical($stored['ordered_history']) !== $pricing->canonical($history)) {
                throw new InvalidArgumentException('Fractional credit omits or reorders original issue history.');
            }
            $restored = $calculator->restore($originalPlan, $stored);
            foreach ($restored['credit_evidence'] as $credit) {
                $id = $credit['source_line_id'];
                unset($credit['source_line_id']);
                $history[$id][] = $credit;
            }
        }
        ksort($history, SORT_STRING);
        return $history;
    }
}

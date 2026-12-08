<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Shared pre-save and XML limits for the currently representable categorized subset. */
class ZatcaCategorizedDocumentRules
{
    public function assertSupported(array $plan): void
    {
        $plan = match ($plan['version'] ?? null) {
            3 => (new ZatcaCategorizedPricingPlan)->restore($plan),
            4 => (new ZatcaCategorizedChargePricingPlan)->restore($plan),
            default => throw new InvalidArgumentException('Unsupported categorized document pricing version.'),
        };
        $groups = [];
        foreach ($plan['totals']['vat_breakdown'] as $group) {
            $tax = $group['tax'];
            $key = $tax['category'].'|'.$tax['rate'];
            if (isset($groups[$key])) {
                throw new InvalidArgumentException('Multiple reasons within one category/rate need a verified XML mapping; distinct reasons were not merged or discarded.');
            }
            $groups[$key] = true;
            if (in_array($tax['reason_code'], ['VATEX-SA-EDU', 'VATEX-SA-HEA', 'VATEX-SA-32', 'VATEX-SA-33'], true)) {
                throw new InvalidArgumentException('This tax reason requires the buyer/export transaction adapter before submission.');
            }
        }
    }
}

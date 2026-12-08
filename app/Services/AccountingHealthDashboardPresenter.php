<?php

namespace App\Services;

/**
 * A presentation-only projection for the ordinary Accounting Health dashboard.
 *
 * Never mutates accounting check results, issues, certification metadata, or
 * deep-scan evidence. Safe for already cached health results in the session.
 */
final class AccountingHealthDashboardPresenter
{
    /**
     * @param array<string, array<string, mixed>> $groups
     * @return array<string, array<string, mixed>>
     */
    public function groups(array $groups): array
    {
        $visible = [];

        // Advanced historical and tax diagnostics are available through the
        // technical/issue views; the ordinary overview has three areas only.
        foreach (['financial_records', 'transaction_processing', 'accounting_setup'] as $key) {
            if (!isset($groups[$key]) || !is_array($groups[$key])) {
                continue;
            }

            $group = $groups[$key];
            $completedChecks = array_filter(
                $group['checks'] ?? [],
                fn ($check) => is_array($check)
                    && in_array($check['status'] ?? null, ['pass', 'warn', 'fail', 'scan_failed'], true)
            );

            // An area with no executed checks must not appear as a disabled
            // or Not Checked card on the customer-facing page.
            if ($completedChecks === []) {
                continue;
            }

            $statuses = array_column($completedChecks, 'status');
            $rawStatus = count(array_intersect($statuses, ['fail', 'scan_failed'])) > 0
                ? 'fail'
                : (in_array('warn', $statuses, true) ? 'warn' : 'pass');
            $displayStatus = match ($rawStatus) {
                'pass' => 'healthy',
                'fail' => 'action_required',
                default => 'needs_review',
            };

            $group['checks'] = $completedChecks;
            $group['status'] = $rawStatus;
            $group['display_status'] = $displayStatus;
            $group['display_status_key'] = 'accounting_health_status_' . $displayStatus;
            $group['tone'] = match ($displayStatus) {
                'healthy' => 'pass',
                'action_required' => 'fail',
                default => 'warn',
            };
            $group['summary_key'] = 'accounting_health_group_' . $key . '_' . $displayStatus;

            $visible[$key] = $group;
        }

        return $visible;
    }
}

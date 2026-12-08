<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Inventory;

use App\Services\Read\InventoryReadService;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class BatchExpiryEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?InventoryReadService $inventoryReadService = null
    ) {
        $this->inventoryReadService ??= app(InventoryReadService::class);
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        $daysThreshold = max(7, min((int) ($parameters['days_threshold'] ?? 30), 90));
        $limit = max(1, min((int) ($parameters['limit'] ?? 15), 50));

        $alerts = $this->inventoryReadService->batchExpiryAlerts($context, $daysThreshold, $limit);

        if (empty($alerts)) {
            return new InsightResult(
                key: 'inventory.batch_expiry',
                title: 'Batch Expiry Risk',
                summary: "No batches are expired or expiring within the next {$daysThreshold} days.",
                severity: InsightSeverity::INFO,
                category: 'inventory',
                specialist: 'supply',
                metrics: [
                    'expired_count' => 0,
                    'expiring_soon_count' => 0,
                    'total_batches_at_risk' => 0,
                    'days_threshold' => $daysThreshold,
                ],
                evidence: [],
                scope: [],
                hasCondition: false
            );
        }

        $expiredCount = 0;
        $expiringCriticalCount = 0; // <= 7 days
        $expiringWarningCount = 0; // <= 30 days

        foreach ($alerts as $batch) {
            $days = (int) $batch['days_remaining'];
            if ($days < 0) {
                $expiredCount++;
            } elseif ($days <= 7) {
                $expiringCriticalCount++;
            } else {
                $expiringWarningCount++;
            }
        }

        $severity = InsightSeverity::INFO;
        if ($expiredCount > 0 || $expiringCriticalCount > 0) {
            $severity = InsightSeverity::CRITICAL;
        } elseif ($expiringWarningCount > 0) {
            $severity = InsightSeverity::WARNING;
        }

        $totalBatches = count($alerts);
        $summaryParts = [];
        if ($expiredCount > 0) {
            $summaryParts[] = "{$expiredCount} batch(es) have already expired";
        }
        if ($expiringCriticalCount > 0) {
            $summaryParts[] = "{$expiringCriticalCount} batch(es) expire within 7 days";
        }
        if ($expiringWarningCount > 0) {
            $summaryParts[] = "{$expiringWarningCount} batch(es) expire within {$daysThreshold} days";
        }

        $summary = implode(', and ', $summaryParts) . '.';

        return new InsightResult(
            key: 'inventory.batch_expiry',
            title: 'Batch Expiry Risk',
            summary: $summary,
            severity: $severity,
            category: 'inventory',
            specialist: 'supply',
            metrics: [
                'expired_count' => $expiredCount,
                'expiring_7_days' => $expiringCriticalCount,
                'expiring_soon_count' => $expiringWarningCount,
                'total_batches_at_risk' => $totalBatches,
                'days_threshold' => $daysThreshold,
            ],
            evidence: $alerts,
            scope: [],
            recommendedQuestions: [
                'What batches are expiring soon',
                'Show product batch stock',
            ],
            recommendedActions: [
                'Immediately segregate expired batches to prevent inadvertent sales.',
                'Prioritize or discount batches expiring within 30 days.',
            ],
            hasCondition: true
        );
    }
}

<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Inventory;

use App\Services\Read\InventoryReadService;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class SlowMovingStockEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?InventoryReadService $inventoryReadService = null
    ) {
        $this->inventoryReadService ??= app(InventoryReadService::class);
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        $lookbackDays = max(14, min((int) ($parameters['lookback_days'] ?? 30), 180));
        $limit = max(1, min((int) ($parameters['limit'] ?? 10), 30));

        $report = $this->inventoryReadService->slowMovingProductsReport($context, $lookbackDays, $limit);
        $totalCount = (int) ($report['total_count'] ?? 0);
        $rows = $report['rows'] ?? [];

        $hasCondition = $totalCount > 0;
        $severity = $totalCount > 10 ? InsightSeverity::WARNING : ($hasCondition ? InsightSeverity::ATTENTION : InsightSeverity::INFO);

        $summary = $hasCondition
            ? "{$totalCount} products with stock on hand have had no net sales over the last {$lookbackDays} days."
            : "No slow-moving inventory detected over the last {$lookbackDays} days.";

        return new InsightResult(
            key: 'inventory.slow_moving',
            title: 'Slow-Moving Inventory',
            summary: $summary,
            severity: $severity,
            category: 'inventory',
            specialist: 'supply',
            metrics: [
                'slow_moving_count' => $totalCount,
                'lookback_days' => $lookbackDays,
            ],
            evidence: $rows,
            scope: [],
            recommendedQuestions: [
                'Show slow-moving products',
                'What stock might run out',
                'Show products with dead stock',
            ],
            recommendedActions: [
                'Review pricing, promotions, or bundling for stale inventory.',
                'Consider transferring excess stock to faster-selling locations.',
            ],
            hasCondition: $hasCondition
        );
    }
}

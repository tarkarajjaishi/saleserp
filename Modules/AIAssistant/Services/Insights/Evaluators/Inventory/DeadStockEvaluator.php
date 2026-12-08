<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Inventory;

use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Modules\AIAssistant\Services\NetProductMovementService;

class DeadStockEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?NetProductMovementService $movementService = null
    ) {
        $this->movementService ??= app(NetProductMovementService::class);
    }

    private function resolveScope(AssistantAccessContext|WarehouseScope $context): array
    {
        $isRestricted = $context instanceof WarehouseScope ? $context->isRestricted : $context->isRestrictedWarehouseAccess;
        $allowedWarehouseIds = $context instanceof WarehouseScope ? $context->warehouseIds : $context->allowedWarehouseIds;
        $ownUserId = $context->ownUserId;

        return [$isRestricted, $allowedWarehouseIds, $ownUserId];
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        [$isRestricted, $allowedWarehouseIds, $ownUserId] = $this->resolveScope($context);

        if ($isRestricted && empty($allowedWarehouseIds)) {
            return null;
        }

        if ($ownUserId !== null) {
            return null;
        }

        $deadStockDays = max(60, min((int) ($parameters['dead_stock_days'] ?? config('aiassistant.insights.dead_stock_days', 90)), 365));
        $limit = max(1, min((int) ($parameters['limit'] ?? 10), 30));

        $candidateData = $this->movementService->getDeadStockCandidates($context, $deadStockDays, $limit, $parameters);

        $totalCount = (int) ($candidateData['total_count'] ?? 0);
        $rows = $candidateData['rows'] ?? [];
        $totalCapital = (float) ($candidateData['total_capital_tied_up'] ?? 0.0);

        $hasCondition = $totalCount > 0;
        $severity = $totalCount > 20 ? InsightSeverity::CRITICAL : ($totalCount > 5 ? InsightSeverity::WARNING : ($hasCondition ? InsightSeverity::ATTENTION : InsightSeverity::INFO));

        $summary = $hasCondition
            ? "{$totalCount} product(s) have positive stock on hand with zero net sales over the last {$deadStockDays} complete days."
            : "No dead stock detected (no products with zero net sales exceeding {$deadStockDays} days).";

        return new InsightResult(
            key: 'inventory.dead_stock',
            title: 'Dead Stock Attention',
            summary: $summary,
            severity: $severity,
            category: 'inventory',
            specialist: 'supply',
            metrics: [
                'dead_stock_count' => $totalCount,
                'dead_stock_days' => $deadStockDays,
                'displayed_sample_cost' => $totalCapital,
                'sample_cost_tied_up' => $totalCapital,
            ],
            evidence: $rows,
            scope: ['warehouse_ids' => $allowedWarehouseIds, 'is_restricted' => $isRestricted],
            recommendedQuestions: [
                'Show slow-moving products',
                'Show low-stock products',
            ],
            recommendedActions: [
                'Evaluate clearance discounts, supplier returns, or liquidating dead inventory to free up capital.',
            ],
            hasCondition: $hasCondition
        );
    }
}

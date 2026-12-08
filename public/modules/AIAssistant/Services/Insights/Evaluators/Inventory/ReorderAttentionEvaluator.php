<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Inventory;

use App\Services\Read\InventoryReadService;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class ReorderAttentionEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?InventoryReadService $inventoryReadService = null
    ) {
        $this->inventoryReadService ??= app(InventoryReadService::class);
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

        $limit = max(1, min((int) ($parameters['limit'] ?? 10), 30));

        // 1. Get products at or below alert quantity
        $lowStockReport = $this->inventoryReadService->lowStockReport($context, $limit);
        $totalLowStockCount = (int) ($lowStockReport['total_count'] ?? 0);
        $lowStockRows = $lowStockReport['rows'] ?? [];

        if ($totalLowStockCount === 0) {
            return new InsightResult(
                key: 'inventory.reorder_attention',
                title: 'Reorder Attention',
                summary: 'No products are currently at or below their alert quantity threshold.',
                severity: InsightSeverity::INFO,
                category: 'inventory',
                specialist: 'supply',
                metrics: [
                    'reorder_count' => 0,
                    'urgent_count' => 0,
                ],
                evidence: [],
                scope: ['warehouse_ids' => $allowedWarehouseIds, 'is_restricted' => $isRestricted],
                hasCondition: false
            );
        }

        // 2. Augment with shortage calculations
        $evidence = [];
        $urgentCount = 0;

        foreach ($lowStockRows as $item) {
            $currentQty = (float) $item['current_qty'];
            $alertQty = (float) $item['alert_qty'];

            if ($alertQty <= 0) {
                continue;
            }

            // Shortage quantity needed to restore configured alert threshold
            $shortage = max(1.0, round($alertQty - $currentQty, 1));
            $isUrgent = $currentQty <= 0 || ($currentQty / $alertQty) <= 0.5;

            if ($isUrgent) {
                $urgentCount++;
            }

            $evidence[] = [
                'product' => $item['product'],
                'current_qty' => $currentQty,
                'alert_qty' => $alertQty,
                'shortage_qty' => $shortage,
                'quantity_to_restore_threshold' => $shortage,
                'urgency' => $isUrgent ? 'urgent' : 'standard',
            ];
        }

        $severity = $urgentCount > 0 ? InsightSeverity::WARNING : InsightSeverity::ATTENTION;
        $summary = "{$totalLowStockCount} products are at or below reorder alert quantities" .
            ($urgentCount > 0 ? ", including {$urgentCount} urgent items" : '') .
            ". Replenishment quantities indicate shortage needed to restore configured thresholds.";

        return new InsightResult(
            key: 'inventory.reorder_attention',
            title: 'Reorder Attention',
            summary: $summary,
            severity: $severity,
            category: 'inventory',
            specialist: 'supply',
            metrics: [
                'reorder_count' => $totalLowStockCount,
                'urgent_count' => $urgentCount,
            ],
            evidence: $evidence,
            scope: ['warehouse_ids' => $allowedWarehouseIds, 'is_restricted' => $isRestricted],
            recommendedQuestions: [
                'Show low-stock products',
                'What stock might run out',
                'Show recent purchases',
            ],
            recommendedActions: [
                'Create purchase orders for urgent items below 50% of alert quantity.',
            ],
            hasCondition: true
        );
    }
}

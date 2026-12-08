<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Inventory;

use App\Services\Read\SalesReadService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Modules\AIAssistant\Services\NetProductMovementService;

class StockoutRiskEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?SalesReadService $salesReadService = null,
        private ?NetProductMovementService $movementService = null
    ) {
        $this->salesReadService ??= app(SalesReadService::class);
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

        $lookbackDays = max(7, min((int) ($parameters['lookback_days'] ?? config('aiassistant.insights.stockout_lookback_days', 30)), 90));
        $warningCoverDays = max(1, min((int) ($parameters['cover_warning_days'] ?? config('aiassistant.insights.stockout_cover_warning_days', 14)), 60));
        $limit = max(1, min((int) ($parameters['limit'] ?? 10), 30));

        // Use exact complete calendar days ending yesterday (exclude partial current day)
        $endDate = Carbon::yesterday()->toDateString();
        $startDate = Carbon::yesterday()->subDays($lookbackDays - 1)->toDateString();

        $movementCollection = $this->movementService->getMovementByProductAndVariant(
            $context,
            $startDate,
            $endDate,
            $parameters
        );

        $itemsWithNetSales = [];
        $productIds = [];
        foreach ($movementCollection as $item) {
            if ($item['net_qty'] > 0) {
                $vKey = ($item['product_id']) . '_' . ($item['variant_id'] ?? '0');
                $itemsWithNetSales[$vKey] = [
                    'product_id' => $item['product_id'],
                    'variant_id' => $item['variant_id'],
                    'net_sold' => $item['net_qty'],
                ];
                $productIds[$item['product_id']] = true;
            }
        }

        if (empty($itemsWithNetSales)) {
            return new InsightResult(
                key: 'inventory.stockout_risk',
                title: 'Stockout Risk Attention',
                summary: "No products currently at stockout risk based on sales over the last {$lookbackDays} days.",
                severity: InsightSeverity::INFO,
                category: 'inventory',
                specialist: 'supply',
                metrics: [
                    'stockout_count' => 0,
                    'out_of_stock_count' => 0,
                    'critical_count' => 0,
                    'warning_count' => 0,
                    'lookback_days' => $lookbackDays,
                    'cover_warning_days' => $warningCoverDays,
                ],
                evidence: [],
                scope: ['warehouse_ids' => $allowedWarehouseIds, 'is_restricted' => $isRestricted],
                hasCondition: false
            );
        }

        $distinctProductIds = array_keys($productIds);

        // 5. Query available stock for these products and variants
        $stockQuery = DB::table('products')
            ->where('products.is_active', true)
            ->whereIn('products.id', $distinctProductIds);

        if ($isRestricted) {
            $stockQuery->join('product_warehouse', 'products.id', '=', 'product_warehouse.product_id')
                ->whereIn('product_warehouse.warehouse_id', $allowedWarehouseIds)
                ->select(
                    'products.id',
                    'products.name',
                    'products.code',
                    'products.alert_quantity',
                    'products.is_variant',
                    'product_warehouse.variant_id',
                    DB::raw('COALESCE(SUM(product_warehouse.qty), 0) as current_stock')
                )
                ->groupBy(
                    'products.id',
                    'products.name',
                    'products.code',
                    'products.alert_quantity',
                    'products.is_variant',
                    'product_warehouse.variant_id'
                );
        } else {
            $stockQuery->leftJoin('product_warehouse', 'products.id', '=', 'product_warehouse.product_id')
                ->select(
                    'products.id',
                    'products.name',
                    'products.code',
                    'products.alert_quantity',
                    'products.is_variant',
                    'product_warehouse.variant_id',
                    DB::raw('COALESCE(SUM(product_warehouse.qty), 0) as current_stock')
                )
                ->groupBy(
                    'products.id',
                    'products.name',
                    'products.code',
                    'products.alert_quantity',
                    'products.is_variant',
                    'product_warehouse.variant_id'
                );
        }

        $stockRows = $stockQuery->get();

        // Map variant names and codes if present
        $variantInfo = [];
        if (Schema::hasTable('product_variants') && Schema::hasTable('variants')) {
            $pvRows = DB::table('product_variants')
                ->join('variants', 'product_variants.variant_id', '=', 'variants.id')
                ->whereIn('product_variants.product_id', $distinctProductIds)
                ->select(
                    'product_variants.product_id',
                    'product_variants.variant_id',
                    'product_variants.item_code',
                    'variants.name as variant_name'
                )->get();

            foreach ($pvRows as $pv) {
                $variantInfo[$pv->product_id . '_' . $pv->variant_id] = [
                    'name' => $pv->variant_name,
                    'code' => $pv->item_code,
                ];
            }
        }

        $atRisk = [];
        $outOfStockCount = 0;
        $criticalCount = 0;
        $warningCount = 0;

        foreach ($stockRows as $row) {
            $vKey = $row->id . '_' . ($row->variant_id ?? '0');
            $salesInfo = $itemsWithNetSales[$vKey] ?? null;

            if (!$salesInfo && !empty($row->variant_id)) {
                continue;
            }
            if (!$salesInfo) {
                continue;
            }

            $netSold = (float) $salesInfo['net_sold'];
            $currentStock = (float) $row->current_stock;
            $dailyVelocity = round($netSold / $lookbackDays, 4);

            $isOutOfStock = $currentStock <= 0;

            if ($dailyVelocity <= 0.0 && !$isOutOfStock) {
                continue;
            }

            $coverDays = ($dailyVelocity > 0) ? round($currentStock / $dailyVelocity, 1) : 0.0;

            // Flag if out of stock or cover days <= warning threshold
            if ($isOutOfStock || $coverDays <= $warningCoverDays) {
                $isCritical = $isOutOfStock || $coverDays <= 3.0;

                if ($isOutOfStock) {
                    $outOfStockCount++;
                    $criticalCount++;
                } elseif ($isCritical) {
                    $criticalCount++;
                } else {
                    $warningCount++;
                }

                $varDetails = $variantInfo[$vKey] ?? null;
                $displayName = $varDetails && !empty($varDetails['name'])
                    ? "{$row->name} ({$varDetails['name']})"
                    : (string) $row->name;
                $displayCode = $varDetails && !empty($varDetails['code'])
                    ? (string) $varDetails['code']
                    : (string) $row->code;

                $atRisk[] = [
                    'product_id' => (int) $row->id,
                    'variant_id' => $row->variant_id ? (int) $row->variant_id : null,
                    'name' => $displayName,
                    'code' => $displayCode,
                    'current_stock' => $currentStock,
                    'daily_velocity' => round($dailyVelocity, 3),
                    'cover_days' => $coverDays,
                    'alert_quantity' => (float) ($row->alert_quantity ?? 0),
                    'status' => $isOutOfStock ? 'out_of_stock' : 'low_cover',
                    'severity' => $isCritical ? InsightSeverity::CRITICAL : InsightSeverity::WARNING,
                ];
            }
        }

        // Sort by cover days ascending (out of stock and nearest stockout first)
        usort($atRisk, fn($a, $b) => $a['cover_days'] <=> $b['cover_days']);

        $totalRiskCount = count($atRisk);
        $evidence = array_slice($atRisk, 0, $limit);

        $severity = InsightSeverity::INFO;
        if ($criticalCount > 0) {
            $severity = InsightSeverity::CRITICAL;
        } elseif ($warningCount > 0) {
            $severity = InsightSeverity::WARNING;
        }

        $hasCondition = $totalRiskCount > 0;
        $summaryParts = [];
        if ($outOfStockCount > 0) {
            $summaryParts[] = "{$outOfStockCount} item(s) are completely out of stock";
        }
        if ($criticalCount > $outOfStockCount) {
            $critCover = $criticalCount - $outOfStockCount;
            $summaryParts[] = "{$critCover} item(s) have critical stock cover (<= 3 days)";
        }
        if ($warningCount > 0) {
            $summaryParts[] = "{$warningCount} item(s) are approaching stockout (<= {$warningCoverDays} days)";
        }

        $summary = $hasCondition
            ? implode(', ', $summaryParts) . " based on net sales velocity over the last {$lookbackDays} complete days."
            : "All actively selling products have healthy stock levels exceeding {$warningCoverDays} days of cover.";

        return new InsightResult(
            key: 'inventory.stockout_risk',
            title: 'Stockout Risk Attention',
            summary: $summary,
            severity: $severity,
            category: 'inventory',
            specialist: 'supply',
            metrics: [
                'stockout_count' => $totalRiskCount,
                'out_of_stock_count' => $outOfStockCount,
                'critical_count' => $criticalCount,
                'warning_count' => $warningCount,
                'lookback_days' => $lookbackDays,
                'cover_warning_days' => $warningCoverDays,
            ],
            evidence: $evidence,
            scope: ['warehouse_ids' => $allowedWarehouseIds, 'is_restricted' => $isRestricted],
            recommendedQuestions: [
                'Show low-stock products',
                'Show slow-moving products',
                'What batches are expiring soon',
            ],
            recommendedActions: [
                'Review supplier purchase orders for items nearing zero stock cover.',
                'Adjust stock reorder points or initiate urgent stock transfers.',
            ],
            hasCondition: $hasCondition
        );
    }
}

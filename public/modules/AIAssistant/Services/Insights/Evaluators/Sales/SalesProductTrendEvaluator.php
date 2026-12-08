<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Sales;

use App\Services\Read\SalesReadService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Modules\AIAssistant\Services\NetProductMovementService;

class SalesProductTrendEvaluator implements InsightEvaluatorInterface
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

    private function queryPeriodNetSales(
        string $startDate,
        string $endDate,
        AssistantAccessContext|WarehouseScope $context
    ): array {
        $movements = $this->movementService->getMovementByProductAndVariant($context, $startDate, $endDate);

        $result = [];
        foreach ($movements as $m) {
            $pid = $m['product_id'];
            if (!isset($result[$pid])) {
                $result[$pid] = ['qty' => 0.0, 'revenue' => 0.0];
            }
            $result[$pid]['qty'] += $m['net_qty'];
            $result[$pid]['revenue'] += $m['net_revenue'];
        }

        return $result;
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        [$isRestricted, $allowedWarehouseIds, $ownUserId] = $this->resolveScope($context);

        if ($isRestricted && empty($allowedWarehouseIds)) {
            return null;
        }

        $periodDays = max(7, min((int) ($parameters['period_days'] ?? 14), 60));
        $limit = max(1, min((int) ($parameters['limit'] ?? 5), 20));

        $yesterday = Carbon::yesterday();
        $currEnd = $yesterday->toDateString();
        $currStart = $yesterday->copy()->subDays($periodDays - 1)->toDateString();

        $prevEnd = $yesterday->copy()->subDays($periodDays)->toDateString();
        $prevStart = $yesterday->copy()->subDays($periodDays * 2 - 1)->toDateString();

        $currSales = $this->queryPeriodNetSales($currStart, $currEnd, $context);
        $prevSales = $this->queryPeriodNetSales($prevStart, $prevEnd, $context);

        $allProductIds = array_unique(array_merge(array_keys($currSales), array_keys($prevSales)));

        if (empty($allProductIds)) {
            return new InsightResult(
                key: 'sales.product_trend',
                title: 'Product Sales Trends',
                summary: "No product sales movement recorded in the last {$periodDays} complete days.",
                severity: InsightSeverity::INFO,
                category: 'sales',
                specialist: 'sales',
                metrics: ['period_days' => $periodDays, 'products_evaluated' => 0],
                evidence: [],
                scope: ['warehouse_ids' => $allowedWarehouseIds, 'is_restricted' => $isRestricted],
                hasCondition: false
            );
        }

        $products = DB::table('products')
            ->whereIn('id', $allProductIds)
            ->select('id', 'name', 'code')
            ->get()->keyBy('id');

        $trends = [];
        foreach ($allProductIds as $id) {
            $p = $products->get($id);
            $name = $p ? $p->name : "Product #{$id}";
            $code = $p ? $p->code : '';

            $cQty = (float) ($currSales[$id]['qty'] ?? 0.0);
            $pQty = (float) ($prevSales[$id]['qty'] ?? 0.0);
            $qtyDiff = round($cQty - $pQty, 1);

            $cRev = (float) ($currSales[$id]['revenue'] ?? 0.0);
            $pRev = (float) ($prevSales[$id]['revenue'] ?? 0.0);
            $revDiff = round($cRev - $pRev, 2);

            $pct = abs($pQty) > 0.000001 ? round(($qtyDiff / abs($pQty)) * 100, 1) : ($cQty > 0 ? 100.0 : ($cQty < 0 ? -100.0 : 0.0));

            $trends[] = [
                'product_id' => (int) $id,
                'product' => "{$name}" . ($code ? " ({$code})" : ''),
                'current_qty' => $cQty,
                'previous_qty' => $pQty,
                'quantity_change' => $qtyDiff,
                'revenue_change' => $revDiff,
                'percent_change' => $pct,
            ];
        }

        // Top declining products (biggest drop in net qty)
        $declining = array_filter($trends, fn($t) => $t['quantity_change'] < 0);
        usort($declining, fn($a, $b) => $a['quantity_change'] <=> $b['quantity_change']);
        $topDeclining = array_slice($declining, 0, $limit);

        // Top rising products (biggest gain in net qty)
        $rising = array_filter($trends, fn($t) => $t['quantity_change'] > 0);
        usort($rising, fn($a, $b) => $b['quantity_change'] <=> $a['quantity_change']);
        $topRising = array_slice($rising, 0, $limit);

        $hasCondition = !empty($topDeclining) || !empty($topRising);
        $severity = !empty($topDeclining) && $topDeclining[0]['quantity_change'] <= -10 ? InsightSeverity::ATTENTION : InsightSeverity::INFO;

        $summary = "Product net sales trends over the last {$periodDays} complete days: " .
            count($rising) . " products saw net sales gains while " . count($declining) . " products saw net sales declines compared to the prior period.";

        return new InsightResult(
            key: 'sales.product_trend',
            title: 'Product Sales Trends',
            summary: $summary,
            severity: $severity,
            category: 'sales',
            specialist: 'sales',
            metrics: [
                'rising_count' => count($rising),
                'declining_count' => count($declining),
                'period_days' => $periodDays,
            ],
            evidence: [
                'top_rising' => $topRising,
                'top_declining' => $topDeclining,
            ],
            scope: ['warehouse_ids' => $allowedWarehouseIds, 'is_restricted' => $isRestricted],
            recommendedQuestions: [
                'Show top selling products',
                'Show slow-moving products',
                'Compare sales with last week',
            ],
            recommendedActions: [
                'Check inventory levels for rapidly rising items.',
                'Review pricing and marketing for declining product lines.',
            ],
            hasCondition: $hasCondition
        );
    }
}

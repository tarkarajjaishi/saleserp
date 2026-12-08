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

class InactiveCustomersEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?SalesReadService $salesReadService = null
    ) {
        $this->salesReadService ??= app(SalesReadService::class);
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

        $inactiveDays = max(30, min((int) ($parameters['inactive_days'] ?? config('aiassistant.insights.inactive_customer_days', 60)), 365));
        $limit = max(1, min((int) ($parameters['limit'] ?? 10), 30));

        $cutoffDate = Carbon::yesterday()->subDays($inactiveDays - 1)->toDateString();

        // 1. Group active sales by customer
        $query = DB::table('sales')
            ->join('customers', 'sales.customer_id', '=', 'customers.id')
            ->where('customers.is_active', true);

        $this->salesReadService->applyActiveLifecycle($query, 'sales');
        $this->salesReadService->applyScope($query, $context, 'sales.warehouse_id', 'sales.user_id');

        // Only consider customers with at least 2 historical purchases
        $query->select(
            'customers.id',
            'customers.name',
            'customers.phone_number',
            DB::raw('COUNT(sales.id) as order_count'),
            DB::raw('SUM(sales.grand_total) as total_spent'),
            DB::raw('MAX(sales.created_at) as last_purchase_date')
        )
        ->groupBy('customers.id', 'customers.name', 'customers.phone_number')
        ->havingRaw('COUNT(sales.id) >= 2')
        ->havingRaw('MAX(sales.created_at) < ?', [$cutoffDate]);

        $totalCount = DB::query()->fromSub($query, 'sub')->count();

        $rows = $query->orderBy('last_purchase_date', 'asc')
            ->limit($limit)
            ->get();

        $evidence = [];
        foreach ($rows as $row) {
            $lastDate = Carbon::parse($row->last_purchase_date);
            $daysSince = (int) Carbon::yesterday()->diffInDays($lastDate);

            $evidence[] = [
                'customer_id' => (int) $row->id,
                'name' => (string) $row->name,
                'phone' => (string) ($row->phone_number ?: '-'),
                'order_count' => (int) $row->order_count,
                'total_spent' => round((float) $row->total_spent, 2),
                'last_purchase' => $lastDate->format('Y-m-d'),
                'days_inactive' => $daysSince,
            ];
        }

        $hasCondition = $totalCount > 0;
        $severity = $totalCount > 10 ? InsightSeverity::ATTENTION : InsightSeverity::INFO;

        $summary = $hasCondition
            ? "{$totalCount} previously active customer(s) (>= 2 past purchases) have had no qualifying purchases in the last {$inactiveDays} complete days."
            : "No previously active customers have exceeded {$inactiveDays} complete days without a qualifying purchase.";

        return new InsightResult(
            key: 'sales.inactive_customers',
            title: 'Inactive Customers Attention',
            summary: $summary,
            severity: $severity,
            category: 'sales',
            specialist: 'sales',
            metrics: [
                'inactive_customer_count' => $totalCount,
                'inactive_threshold_days' => $inactiveDays,
            ],
            evidence: $evidence,
            scope: ['warehouse_ids' => $allowedWarehouseIds, 'is_restricted' => $isRestricted],
            recommendedQuestions: [
                'Show customer balances',
                'Show sales summary for this month',
            ],
            recommendedActions: [
                'Conduct re-engagement outreach or personalized loyalty promotions for dormant high-value customers.',
            ],
            hasCondition: $hasCondition
        );
    }
}

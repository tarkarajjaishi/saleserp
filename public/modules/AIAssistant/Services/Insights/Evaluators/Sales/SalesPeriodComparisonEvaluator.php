<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Sales;

use App\Services\Read\SalesReadService;
use Carbon\Carbon;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class SalesPeriodComparisonEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?SalesReadService $salesReadService = null
    ) {
        $this->salesReadService ??= app(SalesReadService::class);
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        $periodDays = max(1, min((int) ($parameters['period_days'] ?? 7), 90));
        $declineThreshold = max(5.0, (float) ($parameters['decline_threshold_percent'] ?? config('aiassistant.insights.sales_decline_threshold_pct', 15.0)));

        // Exact equivalent complete calendar periods ending yesterday (exclude partial current day):
        // Current: [yesterday - (periodDays - 1), yesterday]
        // Previous: [yesterday - (periodDays * 2 - 1), yesterday - periodDays]
        $yesterday = Carbon::yesterday();
        $currEnd = $yesterday->toDateString();
        $currStart = $yesterday->copy()->subDays($periodDays - 1)->toDateString();

        $prevEnd = $yesterday->copy()->subDays($periodDays)->toDateString();
        $prevStart = $yesterday->copy()->subDays($periodDays * 2 - 1)->toDateString();

        $currSummary = $this->salesReadService->summary($context, $currStart, $currEnd);
        $prevSummary = $this->salesReadService->summary($context, $prevStart, $prevEnd);

        $currSales = (float) ($currSummary['net_sales'] ?? $currSummary['total_sales'] ?? 0.0);
        $prevSales = (float) ($prevSummary['net_sales'] ?? $prevSummary['total_sales'] ?? 0.0);

        $currOrders = (int) ($currSummary['total_orders'] ?? 0);
        $prevOrders = (int) ($prevSummary['total_orders'] ?? 0);

        $diffSales = round($currSales - $prevSales, 2);
        $diffOrders = $currOrders - $prevOrders;

        $pctChange = 0.0;
        if (abs($prevSales) > 0.000001) {
            $pctChange = round(($diffSales / abs($prevSales)) * 100, 1);
        } elseif ($currSales > 0) {
            $pctChange = 100.0;
        } elseif ($currSales < 0) {
            $pctChange = -100.0;
        }

        $isDecline = $diffSales < 0;
        $absPct = abs($pctChange);

        $severity = InsightSeverity::INFO;
        $hasCondition = false;

        if ($isDecline && $absPct >= $declineThreshold) {
            $hasCondition = true;
            $severity = $absPct >= 30.0 ? InsightSeverity::WARNING : InsightSeverity::ATTENTION;
            $summary = "Sales for the last {$periodDays} complete days are {$absPct}% below the preceding {$periodDays}-day period (Diff: " . number_format($diffSales, 2) . ", Orders: {$diffOrders}).";
        } elseif (!$isDecline && $pctChange >= 20.0 && abs($prevSales) > 0.000001) {
            $hasCondition = true;
            $severity = InsightSeverity::INFO;
            $summary = "Sales for the last {$periodDays} complete days increased by {$pctChange}% compared to the preceding {$periodDays}-day period (Diff: +" . number_format($diffSales, 2) . ", Orders: +{$diffOrders}).";
        } else {
            $summary = "Sales for the last {$periodDays} complete days are relatively stable compared to the preceding {$periodDays}-day period ({$pctChange}% change).";
        }

        return new InsightResult(
            key: 'sales.period_comparison',
            title: 'Sales Period Comparison',
            summary: $summary,
            severity: $severity,
            category: 'sales',
            specialist: 'sales',
            metrics: [
                'current_sales' => $currSales,
                'comparison_sales' => $prevSales,
                'absolute_difference' => $diffSales,
                'percentage_change' => $pctChange,
                'current_orders' => $currOrders,
                'comparison_orders' => $prevOrders,
                'order_count_change' => $diffOrders,
                'period_days' => $periodDays,
            ],
            evidence: [
                [
                    'metric' => 'Net Sales',
                    'current_period' => number_format($currSales, 2),
                    'previous_period' => number_format($prevSales, 2),
                    'difference' => ($diffSales >= 0 ? '+' : '') . number_format($diffSales, 2),
                    'change' => "{$pctChange}%",
                ],
                [
                    'metric' => 'Total Orders',
                    'current_period' => (string) $currOrders,
                    'previous_period' => (string) $prevOrders,
                    'difference' => ($diffOrders >= 0 ? '+' : '') . (string) $diffOrders,
                    'change' => $prevOrders > 0 ? round(($diffOrders / $prevOrders) * 100, 1) . '%' : 'N/A',
                ],
            ],
            scope: [],
            recommendedQuestions: [
                'Show sales summary for this month',
                'Show top selling products',
                'Compare sales with last week',
            ],
            recommendedActions: [
                'Investigate sales channels or active promotional campaigns.',
                'Review quotation conversion rates and order values.',
            ],
            hasCondition: $hasCondition
        );
    }
}

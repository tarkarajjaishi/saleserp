<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Finance;

use App\Services\Read\ExpenseReadService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class ExpensePeriodComparisonEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?ExpenseReadService $expenseReadService = null
    ) {
        $this->expenseReadService ??= app(ExpenseReadService::class);
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        $periodDays = max(7, min((int) ($parameters['period_days'] ?? 30), 90));
        $increaseThreshold = max(5.0, (float) ($parameters['increase_threshold_percent'] ?? config('aiassistant.insights.expense_increase_threshold_pct', 25.0)));
        $minAbsoluteIncrease = max(10.0, (float) ($parameters['min_absolute_increase'] ?? 100.0));

        $yesterday = Carbon::yesterday();
        $currEnd = $yesterday->toDateString();
        $currStart = $yesterday->copy()->subDays($periodDays - 1)->toDateString();

        $prevEnd = $yesterday->copy()->subDays($periodDays)->toDateString();
        $prevStart = $yesterday->copy()->subDays($periodDays * 2 - 1)->toDateString();

        $currSummary = $this->expenseReadService->summary($context, $currStart, $currEnd);
        $prevSummary = $this->expenseReadService->summary($context, $prevStart, $prevEnd);

        $currTotal = (float) ($currSummary['total_expenses'] ?? 0.0);
        $prevTotal = (float) ($prevSummary['total_expenses'] ?? 0.0);
        $diffTotal = round($currTotal - $prevTotal, 2);

        $pctChange = 0.0;
        if ($prevTotal > 0) {
            $pctChange = round(($diffTotal / $prevTotal) * 100, 1);
        } elseif ($currTotal > 0) {
            $pctChange = 100.0;
        }

        // Category breakdown in current period
        $currCatQuery = $this->expenseReadService->baseQuery($context)
            ->whereDate('expenses.created_at', '>=', $currStart)
            ->whereDate('expenses.created_at', '<=', $currEnd)
            ->select(
                'expense_categories.name as category_name',
                DB::raw('COALESCE(SUM(expenses.amount), 0) as total_amount')
            )
            ->groupBy('expense_categories.name')
            ->get()->keyBy('category_name');

        // Category breakdown in previous period
        $prevCatQuery = $this->expenseReadService->baseQuery($context)
            ->whereDate('expenses.created_at', '>=', $prevStart)
            ->whereDate('expenses.created_at', '<=', $prevEnd)
            ->select(
                'expense_categories.name as category_name',
                DB::raw('COALESCE(SUM(expenses.amount), 0) as total_amount')
            )
            ->groupBy('expense_categories.name')
            ->get()->keyBy('category_name');

        $allCategories = $currCatQuery->keys()->merge($prevCatQuery->keys())->unique();

        $categorySpikes = [];
        $evidence = [];

        foreach ($allCategories as $cat) {
            $cAmount = (float) ($currCatQuery->get($cat)->total_amount ?? 0.0);
            $pAmount = (float) ($prevCatQuery->get($cat)->total_amount ?? 0.0);
            $cDiff = round($cAmount - $pAmount, 2);

            $cPct = 0.0;
            if ($pAmount > 0) {
                $cPct = round(($cDiff / $pAmount) * 100, 1);
            } elseif ($cAmount > 0) {
                $cPct = 100.0;
            }

            $evidenceRow = [
                'category' => (string) $cat,
                'current_period' => number_format($cAmount, 2),
                'previous_period' => number_format($pAmount, 2),
                'difference' => ($cDiff >= 0 ? '+' : '') . number_format($cDiff, 2),
                'change_percent' => "{$cPct}%",
            ];
            $evidence[] = $evidenceRow;

            // Only flag category spike if difference meets minimum absolute threshold
            if ($cDiff >= $minAbsoluteIncrease && $cPct >= $increaseThreshold && $cAmount >= $minAbsoluteIncrease) {
                $categorySpikes[] = "{$cat} expenses are {$cPct}% higher (" . number_format($cAmount, 2) . " vs " . number_format($pAmount, 2) . ")";
            }
        }

        // Tiny denominator protection: overall spike requires both percent threshold and minimum absolute dollar increase
        $overallSpike = $diffTotal >= $minAbsoluteIncrease && $pctChange >= $increaseThreshold;
        $hasCondition = $overallSpike || !empty($categorySpikes);

        $severity = InsightSeverity::INFO;
        if ($overallSpike && $pctChange >= 50.0) {
            $severity = InsightSeverity::WARNING;
        } elseif ($hasCondition) {
            $severity = InsightSeverity::ATTENTION;
        }

        if (!empty($categorySpikes)) {
            $summary = implode('. ', $categorySpikes) . " than the previous {$periodDays}-day complete period.";
        } elseif ($overallSpike) {
            $summary = "Total expenses for the last {$periodDays} complete days are {$pctChange}% higher than the previous {$periodDays}-day period (Total: " . number_format($currTotal, 2) . " vs " . number_format($prevTotal, 2) . ").";
        } else {
            $summary = "Expenses for the last {$periodDays} complete days are stable compared to the preceding {$periodDays}-day period ({$pctChange}% change).";
        }

        return new InsightResult(
            key: 'expenses.period_comparison',
            title: 'Expense Movement & Category Spikes',
            summary: $summary,
            severity: $severity,
            category: 'expenses',
            specialist: 'finance',
            metrics: [
                'current_expenses' => $currTotal,
                'previous_expenses' => $prevTotal,
                'difference_amount' => $diffTotal,
                'percentage_change' => $pctChange,
                'spiking_categories_count' => count($categorySpikes),
                'period_days' => $periodDays,
            ],
            evidence: $evidence,
            scope: [],
            recommendedQuestions: [
                'Show expense summary for this month',
                'Show recent expenses',
            ],
            recommendedActions: [
                'Audit major invoices or unexpected operational expenditures in spiking expense categories.',
            ],
            hasCondition: $hasCondition
        );
    }
}

<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Finance;

use App\Services\Read\CustomerReadService;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class ReceivableConcentrationEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?CustomerReadService $customerReadService = null
    ) {
        $this->customerReadService ??= app(CustomerReadService::class);
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        $limit = max(1, min((int) ($parameters['limit'] ?? 10), 30));

        // Use authoritative CustomerReadService dueList
        $dueData = $this->customerReadService->dueList($context, $limit);

        $totalDue = (float) ($dueData['total_due'] ?? 0.0);
        $customerCount = (int) ($dueData['customer_count'] ?? 0);
        $rows = $dueData['rows'] ?? [];

        if ($totalDue <= 0 || empty($rows)) {
            return new InsightResult(
                key: 'receivables.outstanding_concentration',
                title: 'Receivable Exposure & Concentration',
                summary: 'All customer accounts are settled; no outstanding receivables exist.',
                severity: InsightSeverity::INFO,
                category: 'receivables',
                specialist: 'finance',
                metrics: [
                    'total_outstanding' => 0.0,
                    'customer_count' => 0,
                    'top_debtors_concentration_percent' => 0.0,
                ],
                evidence: [],
                scope: [],
                hasCondition: false
            );
        }

        // Calculate concentration of top 2 debtors
        $top2Due = 0.0;
        foreach (array_slice($rows, 0, 2) as $row) {
            $top2Due += (float) ($row['due'] ?? 0.0);
        }

        $concentrationPercent = $totalDue > 0 ? round(($top2Due / $totalDue) * 100, 1) : 0.0;

        $severity = InsightSeverity::INFO;
        if ($concentrationPercent >= 60.0 && $customerCount >= 3) {
            $severity = InsightSeverity::WARNING;
        } elseif ($totalDue > 0) {
            $severity = InsightSeverity::ATTENTION;
        }

        $summary = number_format($totalDue, 2) . " remains outstanding across {$customerCount} customer(s).";
        if ($customerCount >= 2) {
            $summary .= " The top 2 customers account for {$concentrationPercent}% of the total outstanding balance.";
        }

        return new InsightResult(
            key: 'receivables.outstanding_concentration',
            title: 'Receivable Exposure & Concentration',
            summary: $summary,
            severity: $severity,
            category: 'receivables',
            specialist: 'finance',
            metrics: [
                'total_outstanding' => $totalDue,
                'customer_count' => $customerCount,
                'top_debtors_concentration_percent' => $concentrationPercent,
            ],
            evidence: $rows,
            scope: [],
            recommendedQuestions: [
                'Show customer balances',
                'Show payment history',
            ],
            recommendedActions: [
                'Prioritize collection follow-ups with top concentrated debtors to minimize credit risk.',
            ],
            hasCondition: true
        );
    }
}

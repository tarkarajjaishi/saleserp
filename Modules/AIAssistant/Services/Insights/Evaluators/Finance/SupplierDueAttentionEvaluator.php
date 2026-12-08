<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Finance;

use App\Services\Read\SupplierReadService;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class SupplierDueAttentionEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?SupplierReadService $supplierReadService = null
    ) {
        $this->supplierReadService ??= app(SupplierReadService::class);
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        $limit = max(1, min((int) ($parameters['limit'] ?? 10), 30));

        // Use authoritative SupplierReadService dueList
        $dueData = $this->supplierReadService->dueList($context, $limit);

        $totalDue = (float) ($dueData['total_due'] ?? 0.0);
        $supplierCount = (int) ($dueData['supplier_count'] ?? 0);
        $rows = $dueData['rows'] ?? [];

        if ($totalDue <= 0 || empty($rows)) {
            return new InsightResult(
                key: 'payables.supplier_due_attention',
                title: 'Supplier Payables Attention',
                summary: 'All supplier accounts are fully settled; no pending payables exist.',
                severity: InsightSeverity::INFO,
                category: 'payables',
                specialist: 'finance',
                metrics: [
                    'total_supplier_due' => 0.0,
                    'supplier_count' => 0,
                ],
                evidence: [],
                scope: [],
                hasCondition: false
            );
        }

        $severity = $totalDue >= 50000.0 ? InsightSeverity::WARNING : InsightSeverity::ATTENTION;
        $summary = number_format($totalDue, 2) . " remains payable across {$supplierCount} supplier(s).";

        return new InsightResult(
            key: 'payables.supplier_due_attention',
            title: 'Supplier Payables Attention',
            summary: $summary,
            severity: $severity,
            category: 'payables',
            specialist: 'finance',
            metrics: [
                'total_supplier_due' => $totalDue,
                'supplier_count' => $supplierCount,
            ],
            evidence: $rows,
            scope: [],
            recommendedQuestions: [
                'Show supplier dues',
                'Show recent purchases',
            ],
            recommendedActions: [
                'Schedule supplier payments in accordance with cash flow and credit terms.',
            ],
            hasCondition: true
        );
    }
}

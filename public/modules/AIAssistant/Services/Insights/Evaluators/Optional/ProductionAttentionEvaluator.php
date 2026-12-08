<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Optional;

use App\Services\Read\ManufacturingReadService;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class ProductionAttentionEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?ManufacturingReadService $manufacturingReadService = null
    ) {
        $this->manufacturingReadService ??= app(ManufacturingReadService::class);
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        if (!$this->manufacturingReadService->isAvailable()) {
            return null;
        }

        $summary = $this->manufacturingReadService->summary($context);
        if (!($summary['available'] ?? false)) {
            return null;
        }

        $total = (int) ($summary['total_productions'] ?? 0);
        $completed = (int) ($summary['completed_productions'] ?? 0);
        $pending = max(0, $total - $completed);

        $hasCondition = $pending > 0;
        $severity = $pending >= 5 ? InsightSeverity::WARNING : ($hasCondition ? InsightSeverity::ATTENTION : InsightSeverity::INFO);

        $textSummary = $hasCondition
            ? "{$pending} production order(s) are currently in progress or awaiting completion."
            : "All recorded production orders have been completed.";

        return new InsightResult(
            key: 'manufacturing.production_attention',
            title: 'Manufacturing Attention',
            summary: $textSummary,
            severity: $severity,
            category: 'manufacturing',
            specialist: 'supply',
            metrics: [
                'total_productions' => $total,
                'completed_productions' => $completed,
                'pending_productions' => $pending,
                'total_quantity_produced' => (float) ($summary['total_quantity_produced'] ?? 0.0),
            ],
            evidence: [],
            scope: [],
            recommendedQuestions: [
                'Show manufacturing summary',
                'Show recent productions',
            ],
            recommendedActions: [
                'Review raw material availability and production stages for pending orders.',
            ],
            hasCondition: $hasCondition
        );
    }
}

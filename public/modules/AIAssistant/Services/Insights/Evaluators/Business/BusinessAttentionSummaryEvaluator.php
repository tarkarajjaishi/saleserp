<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Business;

use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class BusinessAttentionSummaryEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?InsightEvaluationService $evaluationService = null
    ) {}

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        $this->evaluationService ??= app(InsightEvaluationService::class);

        // Evaluate all insights the user is permitted to see across all specialists
        $activeInsights = $this->evaluationService->evaluateAll($context, null, true, $parameters);

        // Filter out this summary itself to prevent recursion
        $componentInsights = array_filter($activeInsights, fn(InsightResult $r) => $r->key !== 'business.attention_summary');

        if (empty($componentInsights)) {
            $safeQuestions = [];
            if (\Modules\AIAssistant\Services\AgentCapabilityRegistry::isAccessibleForUser('business', $context)) {
                $safeQuestions[] = "Show today's business snapshot";
            }
            if (\Modules\AIAssistant\Services\AgentCapabilityRegistry::isAccessibleForUser('sales', $context)) {
                $safeQuestions[] = "Show today's sales";
            }
            if (\Modules\AIAssistant\Services\AgentCapabilityRegistry::isAccessibleForUser('supply', $context)) {
                $safeQuestions[] = "Show low-stock products";
            }

            return new InsightResult(
                key: 'business.attention_summary',
                title: 'Business Attention Summary',
                summary: 'All monitored business areas are currently within normal operating thresholds. No immediate action required.',
                severity: InsightSeverity::INFO,
                category: 'business',
                specialist: 'business',
                metrics: [
                    'total_attention_items' => 0,
                    'critical_items' => 0,
                    'warning_items' => 0,
                ],
                evidence: [],
                scope: [],
                recommendedQuestions: $safeQuestions,
                recommendedActions: [
                    'Maintain regular operations and check in later for updates.',
                ],
                hasCondition: false
            );
        }

        $criticalCount = 0;
        $warningCount = 0;
        $attentionItems = [];
        $evidence = [];
        $collectedQuestions = [];
        $collectedActions = [];

        foreach ($componentInsights as $insight) {
            if ($insight->severity === InsightSeverity::CRITICAL) {
                $criticalCount++;
            } elseif ($insight->severity === InsightSeverity::WARNING) {
                $warningCount++;
            }

            $evidence[] = [
                'specialist' => $insight->specialist,
                'category' => $insight->category,
                'title' => $insight->title,
                'severity' => $insight->severity,
                'summary' => $insight->summary,
            ];

            $attentionItems[] = "• [{$insight->title}] {$insight->summary}";

            foreach ($insight->recommendedQuestions as $rq) {
                if (!in_array($rq, $collectedQuestions, true)) {
                    $collectedQuestions[] = $rq;
                }
            }

            foreach ($insight->recommendedActions as $ra) {
                if (!in_array($ra, $collectedActions, true)) {
                    $collectedActions[] = $ra;
                }
            }
        }

        $severity = InsightSeverity::INFO;
        if ($criticalCount > 0) {
            $severity = InsightSeverity::CRITICAL;
        } elseif ($warningCount > 0) {
            $severity = InsightSeverity::WARNING;
        } elseif (!empty($componentInsights)) {
            $severity = InsightSeverity::ATTENTION;
        }

        $totalItems = count($componentInsights);
        $summary = "Found {$totalItems} operational item(s) requiring attention: " .
            ($criticalCount > 0 ? "{$criticalCount} critical, " : '') .
            ($warningCount > 0 ? "{$warningCount} warnings. " : '') .
            "\n" . implode("\n", array_slice($attentionItems, 0, 5));

        if (empty($collectedQuestions) && \Modules\AIAssistant\Services\AgentCapabilityRegistry::isAccessibleForUser('business', $context)) {
            $collectedQuestions[] = "Show today's business snapshot";
        }
        if (empty($collectedActions)) {
            $collectedActions[] = 'Review monitored operational areas.';
        }

        return new InsightResult(
            key: 'business.attention_summary',
            title: 'Business Attention Summary',
            summary: $summary,
            severity: $severity,
            category: 'business',
            specialist: 'business',
            metrics: [
                'total_attention_items' => $totalItems,
                'critical_items' => $criticalCount,
                'warning_items' => $warningCount,
            ],
            evidence: $evidence,
            scope: [],
            recommendedQuestions: array_slice($collectedQuestions, 0, 5),
            recommendedActions: array_slice($collectedActions, 0, 4),
            hasCondition: true
        );
    }
}

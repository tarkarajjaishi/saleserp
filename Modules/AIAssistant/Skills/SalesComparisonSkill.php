<?php

namespace Modules\AIAssistant\Skills;

use Modules\AIAssistant\Contracts\AssistantSkill;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\AssistantMessageData;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Services\LocalizedIntentMatcher;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class SalesComparisonSkill implements AssistantSkill
{
    public function __construct(
        private ?InsightEvaluationService $evaluationService = null
    ) {
        $this->evaluationService ??= app(InsightEvaluationService::class);
    }

    public function key(): string
    {
        return 'sales_comparison';
    }

    public function name(): string
    {
        return 'Sales Period Comparison';
    }

    public function description(): string
    {
        return 'Compares sales performance and order volume across equivalent recent periods.';
    }

    public function examples(): array
    {
        return [
            'are sales going down',
            'compare sales with last week',
            'sales comparison',
            'sales trend comparison',
        ];
    }

    public function canHandle(AssistantMessageData $message): bool
    {
        return LocalizedIntentMatcher::matchesSkill($this->key(), $message->content);
    }

    public function handle(AssistantMessageData $message, AssistantContextData $context): AssistantResponseData
    {
        $scope = WarehouseScope::fromContext($context);
        $insight = $this->evaluationService->evaluate('sales.period_comparison', $scope);

        if (!$insight) {
            return new AssistantResponseData(
                textSummary: 'Unable to evaluate sales comparison or access is restricted.',
                responseType: 'text',
                status: 'ok',
                skill: $this->key(),
                specialist: 'sales'
            );
        }

        $cards = [
            ['title' => 'Current Period Sales', 'value' => number_format((float) ($insight->metrics['current_sales'] ?? 0.0), 2)],
            ['title' => 'Prior Period Sales', 'value' => number_format((float) ($insight->metrics['comparison_sales'] ?? 0.0), 2)],
            ['title' => 'Percentage Change', 'value' => ($insight->metrics['percentage_change'] >= 0 ? '+' : '') . $insight->metrics['percentage_change'] . '%'],
        ];

        $table = [];
        if (!empty($insight->evidence)) {
            $table = [
                'columns' => ['Metric', 'Current Period', 'Previous Period', 'Difference', 'Change'],
                'rows' => array_map(fn($e) => [
                    (string) $e['metric'],
                    (string) $e['current_period'],
                    (string) $e['previous_period'],
                    (string) $e['difference'],
                    (string) $e['change'],
                ], $insight->evidence),
            ];
        }

        return new AssistantResponseData(
            textSummary: $insight->summary,
            responseType: !empty($table) ? 'card' : 'text',
            cards: $cards,
            table: $table,
            status: 'ok',
            skill: $this->key(),
            specialist: 'sales',
            suggestedFollowups: $insight->recommendedQuestions
        );
    }
}

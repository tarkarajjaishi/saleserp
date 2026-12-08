<?php

namespace Modules\AIAssistant\Skills;

use Modules\AIAssistant\Contracts\AssistantSkill;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\AssistantMessageData;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Services\LocalizedIntentMatcher;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class ExpenseComparisonSkill implements AssistantSkill
{
    public function __construct(
        private ?InsightEvaluationService $evaluationService = null
    ) {
        $this->evaluationService ??= app(InsightEvaluationService::class);
    }

    public function key(): string
    {
        return 'expense_comparison';
    }

    public function name(): string
    {
        return 'Expense Movement & Category Spikes';
    }

    public function description(): string
    {
        return 'Compares expense levels across equivalent recent periods and detects category-level spikes.';
    }

    public function examples(): array
    {
        return [
            'unusual expenses',
            'expense comparison',
            'compare expenses',
            'expense spikes',
        ];
    }

    public function canHandle(AssistantMessageData $message): bool
    {
        return LocalizedIntentMatcher::matchesSkill($this->key(), $message->content);
    }

    public function handle(AssistantMessageData $message, AssistantContextData $context): AssistantResponseData
    {
        $scope = WarehouseScope::fromContext($context);
        $insight = $this->evaluationService->evaluate('expenses.period_comparison', $scope);

        if (!$insight) {
            return new AssistantResponseData(
                textSummary: 'Unable to evaluate expense comparison or access is restricted.',
                responseType: 'text',
                status: 'ok',
                skill: $this->key(),
                specialist: 'finance'
            );
        }

        $cards = [
            ['title' => 'Current Expenses', 'value' => number_format((float) ($insight->metrics['current_expenses'] ?? 0.0), 2)],
            ['title' => 'Prior Period Expenses', 'value' => number_format((float) ($insight->metrics['previous_expenses'] ?? 0.0), 2)],
            ['title' => 'Change', 'value' => ($insight->metrics['percentage_change'] >= 0 ? '+' : '') . $insight->metrics['percentage_change'] . '%'],
        ];

        $table = [];
        if (!empty($insight->evidence)) {
            $table = [
                'columns' => ['Category', 'Current Period', 'Previous Period', 'Difference', 'Change %'],
                'rows' => array_map(fn($e) => [
                    (string) $e['category'],
                    (string) $e['current_period'],
                    (string) $e['previous_period'],
                    (string) $e['difference'],
                    (string) $e['change_percent'],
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
            specialist: 'finance',
            suggestedFollowups: $insight->recommendedQuestions
        );
    }
}

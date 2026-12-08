<?php

namespace Modules\AIAssistant\Skills;

use Modules\AIAssistant\Contracts\AssistantSkill;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\AssistantMessageData;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Services\LocalizedIntentMatcher;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class ReceivableConcentrationSkill implements AssistantSkill
{
    public function __construct(
        private ?InsightEvaluationService $evaluationService = null
    ) {
        $this->evaluationService ??= app(InsightEvaluationService::class);
    }

    public function key(): string
    {
        return 'receivable_concentration';
    }

    public function name(): string
    {
        return 'Receivable Exposure & Concentration';
    }

    public function description(): string
    {
        return 'Analyzes customer receivable balances and top debtor credit concentration.';
    }

    public function examples(): array
    {
        return [
            'biggest outstanding customers',
            'receivable concentration',
            'debt concentration',
            'top customer balances',
        ];
    }

    public function canHandle(AssistantMessageData $message): bool
    {
        return LocalizedIntentMatcher::matchesSkill($this->key(), $message->content);
    }

    public function handle(AssistantMessageData $message, AssistantContextData $context): AssistantResponseData
    {
        $scope = WarehouseScope::fromContext($context);
        $insight = $this->evaluationService->evaluate('receivables.overdue_concentration', $scope);

        if (!$insight) {
            return new AssistantResponseData(
                textSummary: 'Unable to evaluate receivables or access is restricted.',
                responseType: 'text',
                status: 'ok',
                skill: $this->key(),
                specialist: 'finance'
            );
        }

        $cards = [
            ['title' => 'Total Outstanding Due', 'value' => number_format((float) ($insight->metrics['total_outstanding'] ?? 0.0), 2)],
            ['title' => 'Customers with Due', 'value' => $insight->metrics['customer_count'] ?? 0],
            ['title' => 'Top 2 Concentration', 'value' => ($insight->metrics['top_debtors_concentration_percent'] ?? 0) . '%'],
        ];

        $table = [];
        if (!empty($insight->evidence)) {
            $table = [
                'columns' => ['Customer Name', 'Outstanding Due Balance'],
                'rows' => array_map(fn($e) => [
                    (string) ($e['name'] ?? ''),
                    number_format((float) ($e['due'] ?? 0.0), 2),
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

<?php

namespace Modules\AIAssistant\Skills;

use Modules\AIAssistant\Contracts\AssistantSkill;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\AssistantMessageData;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Services\LocalizedIntentMatcher;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class BusinessAttentionSummarySkill implements AssistantSkill
{
    public function __construct(
        private ?InsightEvaluationService $evaluationService = null
    ) {
        $this->evaluationService ??= app(InsightEvaluationService::class);
    }

    public function key(): string
    {
        return 'business_attention_summary';
    }

    public function name(): string
    {
        return 'Business Attention Summary';
    }

    public function description(): string
    {
        return 'Provides an executive briefing of all business areas and alerts requiring attention.';
    }

    public function examples(): array
    {
        return [
            'what needs my attention today',
            'anything important today',
            'show business alerts',
            'what needs attention',
            'business attention summary',
        ];
    }

    public function canHandle(AssistantMessageData $message): bool
    {
        return LocalizedIntentMatcher::matchesSkill($this->key(), $message->content);
    }

    public function handle(AssistantMessageData $message, AssistantContextData $context): AssistantResponseData
    {
        $scope = WarehouseScope::fromContext($context);
        $insight = $this->evaluationService->evaluate('business.attention_summary', $scope);

        if (!$insight) {
            return new AssistantResponseData(
                textSummary: 'All monitored business areas are currently within normal operating thresholds.',
                responseType: 'text',
                status: 'ok',
                skill: $this->key(),
                specialist: 'business'
            );
        }

        $cards = [
            ['title' => 'Attention Items', 'value' => $insight->metrics['total_attention_items'] ?? 0],
            ['title' => 'Critical Alerts', 'value' => $insight->metrics['critical_items'] ?? 0],
            ['title' => 'Warnings', 'value' => $insight->metrics['warning_items'] ?? 0],
        ];

        $table = [];
        if (!empty($insight->evidence)) {
            $table = [
                'columns' => ['Specialist', 'Category', 'Alert', 'Severity'],
                'rows' => array_map(fn($e) => [
                    (string) ($e['specialist'] ?? ''),
                    (string) ($e['category'] ?? ''),
                    (string) ($e['title'] ?? ''),
                    strtoupper((string) ($e['severity'] ?? '')),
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
            specialist: 'business',
            suggestedFollowups: $insight->recommendedQuestions
        );
    }
}

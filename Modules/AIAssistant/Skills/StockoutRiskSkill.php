<?php

namespace Modules\AIAssistant\Skills;

use Modules\AIAssistant\Contracts\AssistantSkill;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\AssistantMessageData;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Services\LocalizedIntentMatcher;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class StockoutRiskSkill implements AssistantSkill
{
    public function __construct(
        private ?InsightEvaluationService $evaluationService = null
    ) {
        $this->evaluationService ??= app(InsightEvaluationService::class);
    }

    public function key(): string
    {
        return 'stockout_risk';
    }

    public function name(): string
    {
        return 'Stockout Risk Attention';
    }

    public function description(): string
    {
        return 'Identifies actively selling products at risk of running out of stock based on sales velocity.';
    }

    public function examples(): array
    {
        return [
            'what stock might run out',
            'stockout risk',
            'products about to run out',
            'stockout attention',
        ];
    }

    public function canHandle(AssistantMessageData $message): bool
    {
        return LocalizedIntentMatcher::matchesSkill($this->key(), $message->content);
    }

    public function handle(AssistantMessageData $message, AssistantContextData $context): AssistantResponseData
    {
        $scope = WarehouseScope::fromContext($context);
        $insight = $this->evaluationService->evaluate('inventory.stockout_risk', $scope);

        if (!$insight) {
            return new AssistantResponseData(
                textSummary: 'Unable to evaluate stockout risks or access is restricted.',
                responseType: 'text',
                status: 'ok',
                skill: $this->key(),
                specialist: 'supply'
            );
        }

        $cards = [
            ['title' => 'Products at Risk', 'value' => $insight->metrics['stockout_count'] ?? 0],
            ['title' => 'Critical (<= 3 Days)', 'value' => $insight->metrics['critical_count'] ?? 0],
            ['title' => 'Warning (<= 14 Days)', 'value' => $insight->metrics['warning_count'] ?? 0],
        ];

        $table = [];
        if (!empty($insight->evidence)) {
            $table = [
                'columns' => ['Product', 'Current Stock', 'Daily Velocity', 'Cover Days', 'Alert Qty'],
                'rows' => array_map(fn($e) => [
                    "{$e['name']} ({$e['code']})",
                    (string) $e['current_stock'],
                    (string) $e['daily_velocity'],
                    "{$e['cover_days']} days",
                    (string) $e['alert_quantity'],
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
            specialist: 'supply',
            suggestedFollowups: $insight->recommendedQuestions
        );
    }
}

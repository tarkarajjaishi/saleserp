<?php

namespace Modules\AIAssistant\Skills;

use Modules\AIAssistant\Contracts\AssistantSkill;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\AssistantMessageData;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Services\LocalizedIntentMatcher;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class DeadStockSkill implements AssistantSkill
{
    public function __construct(
        private ?InsightEvaluationService $evaluationService = null
    ) {
        $this->evaluationService ??= app(InsightEvaluationService::class);
    }

    public function key(): string
    {
        return 'dead_stock';
    }

    public function name(): string
    {
        return 'Dead Stock Attention';
    }

    public function description(): string
    {
        return 'Identifies stagnant inventory with positive stock and zero sales over 90+ days.';
    }

    public function examples(): array
    {
        return [
            'show dead stock',
            'dead stock products',
            'stagnant inventory',
            'products with zero sales in 90 days',
        ];
    }

    public function canHandle(AssistantMessageData $message): bool
    {
        return LocalizedIntentMatcher::matchesSkill($this->key(), $message->content);
    }

    public function handle(AssistantMessageData $message, AssistantContextData $context): AssistantResponseData
    {
        $scope = WarehouseScope::fromContext($context);
        $insight = $this->evaluationService->evaluate('inventory.dead_stock', $scope);

        if (!$insight) {
            return new AssistantResponseData(
                textSummary: 'Unable to evaluate dead stock or access is restricted.',
                responseType: 'text',
                status: 'ok',
                skill: $this->key(),
                specialist: 'supply'
            );
        }

        $cards = [
            ['title' => 'Dead Stock Products', 'value' => $insight->metrics['dead_stock_count'] ?? 0],
            ['title' => 'Threshold Period', 'value' => ($insight->metrics['dead_stock_days'] ?? 90) . ' Days'],
            ['title' => 'Capital Tied Up', 'value' => number_format((float) ($insight->metrics['sample_cost_tied_up'] ?? 0.0), 2)],
        ];

        $table = [];
        if (!empty($insight->evidence)) {
            $table = [
                'columns' => ['Product', 'Stock', 'Unit Cost', 'Total Cost', 'Last Sale'],
                'rows' => array_map(fn($e) => [
                    (string) $e['product'],
                    (string) $e['stock'],
                    number_format((float) $e['unit_cost'], 2),
                    number_format((float) $e['total_cost'], 2),
                    (string) $e['last_sale'],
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

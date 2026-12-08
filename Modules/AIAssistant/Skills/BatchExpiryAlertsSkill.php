<?php

namespace Modules\AIAssistant\Skills;

use Modules\AIAssistant\Contracts\AssistantSkill;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\AssistantMessageData;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Services\LocalizedIntentMatcher;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class BatchExpiryAlertsSkill implements AssistantSkill
{
    public function __construct(
        private ?InsightEvaluationService $evaluationService = null
    ) {
        $this->evaluationService ??= app(InsightEvaluationService::class);
    }

    public function key(): string
    {
        return 'batch_expiry_alerts';
    }

    public function name(): string
    {
        return 'Batch Expiry Alerts';
    }

    public function description(): string
    {
        return 'Identifies product batches that are expired or expiring within 30 to 90 days.';
    }

    public function examples(): array
    {
        return [
            'products expiring this month',
            'expiring batches',
            'batch expiry alerts',
            'what batches are expiring soon',
        ];
    }

    public function canHandle(AssistantMessageData $message): bool
    {
        return LocalizedIntentMatcher::matchesSkill($this->key(), $message->content);
    }

    public function handle(AssistantMessageData $message, AssistantContextData $context): AssistantResponseData
    {
        $scope = WarehouseScope::fromContext($context);
        $insight = $this->evaluationService->evaluate('inventory.batch_expiry', $scope);

        if (!$insight) {
            return new AssistantResponseData(
                textSummary: 'Unable to evaluate batch expiry or access is restricted.',
                responseType: 'text',
                status: 'ok',
                skill: $this->key(),
                specialist: 'supply'
            );
        }

        $cards = [
            ['title' => 'Expired Batches', 'value' => $insight->metrics['expired_count'] ?? 0],
            ['title' => 'Expiring in 7 Days', 'value' => $insight->metrics['expiring_7_days'] ?? 0],
            ['title' => 'Total Batches at Risk', 'value' => $insight->metrics['total_batches_at_risk'] ?? 0],
        ];

        $table = [];
        if (!empty($insight->evidence)) {
            $table = [
                'columns' => ['Product', 'Batch No', 'Expiry Date', 'Days Remaining', 'Qty', 'Warehouse'],
                'rows' => array_map(fn($e) => [
                    "{$e['product']} ({$e['product_code']})",
                    (string) $e['batch_no'],
                    (string) $e['expired_date'],
                    (string) $e['days_remaining'],
                    (string) $e['qty'],
                    (string) ($e['warehouse'] ?? 'All'),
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

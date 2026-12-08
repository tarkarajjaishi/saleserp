<?php

namespace Modules\AIAssistant\Skills;

use Modules\AIAssistant\Contracts\AssistantSkill;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\AssistantMessageData;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Services\LocalizedIntentMatcher;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class InactiveCustomersSkill implements AssistantSkill
{
    public function __construct(
        private ?InsightEvaluationService $evaluationService = null
    ) {
        $this->evaluationService ??= app(InsightEvaluationService::class);
    }

    public function key(): string
    {
        return 'inactive_customers';
    }

    public function name(): string
    {
        return 'Inactive Customers Attention';
    }

    public function description(): string
    {
        return 'Identifies previously active customers with no purchases in the last 60+ days.';
    }

    public function examples(): array
    {
        return [
            'inactive customers',
            'dormant customers',
            'customers without recent purchases',
            'inactive customer attention',
        ];
    }

    public function canHandle(AssistantMessageData $message): bool
    {
        return LocalizedIntentMatcher::matchesSkill($this->key(), $message->content);
    }

    public function handle(AssistantMessageData $message, AssistantContextData $context): AssistantResponseData
    {
        $scope = WarehouseScope::fromContext($context);
        $insight = $this->evaluationService->evaluate('sales.inactive_customers', $scope);

        if (!$insight) {
            return new AssistantResponseData(
                textSummary: 'Unable to evaluate customer activity or access is restricted.',
                responseType: 'text',
                status: 'ok',
                skill: $this->key(),
                specialist: 'sales'
            );
        }

        $cards = [
            ['title' => 'Inactive Customers', 'value' => $insight->metrics['inactive_customer_count'] ?? 0],
            ['title' => 'Inactivity Threshold', 'value' => ($insight->metrics['inactive_threshold_days'] ?? 60) . ' Days'],
        ];

        $table = [];
        if (!empty($insight->evidence)) {
            $table = [
                'columns' => ['Customer', 'Phone', 'Total Past Orders', 'Historical Spend', 'Last Purchase', 'Days Inactive'],
                'rows' => array_map(fn($e) => [
                    (string) $e['name'],
                    (string) $e['phone'],
                    (string) $e['order_count'],
                    number_format((float) $e['total_spent'], 2),
                    (string) $e['last_purchase'],
                    (string) $e['days_inactive'],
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

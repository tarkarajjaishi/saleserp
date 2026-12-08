<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Optional;

use App\Services\Read\RestaurantReadService;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class RestaurantOccupancyEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?RestaurantReadService $restaurantReadService = null
    ) {
        $this->restaurantReadService ??= app(RestaurantReadService::class);
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        if (!$this->restaurantReadService->isAvailable()) {
            return null;
        }

        $summary = $this->restaurantReadService->tableSummary($context);
        if (!($summary['available'] ?? false)) {
            return null;
        }

        $totalTables = (int) ($summary['total_tables'] ?? 0);
        if ($totalTables === 0) {
            return null;
        }

        $occupied = (int) ($summary['occupied_tables'] ?? 0);
        $available = (int) ($summary['available_tables'] ?? 0);
        $occupancyRate = (float) ($summary['occupancy_rate_pct'] ?? 0.0);

        $severity = InsightSeverity::INFO;
        if ($occupancyRate >= 90.0) {
            $severity = InsightSeverity::WARNING;
        } elseif ($occupancyRate >= 75.0) {
            $severity = InsightSeverity::ATTENTION;
        }

        $summaryText = "Dining room occupancy is currently at {$occupancyRate}% ({$occupied} of {$totalTables} tables occupied, {$available} available).";

        return new InsightResult(
            key: 'restaurant.table_occupancy',
            title: 'Dining Room Occupancy',
            summary: $summaryText,
            severity: $severity,
            category: 'restaurant',
            specialist: 'restaurant',
            metrics: [
                'total_tables' => $totalTables,
                'occupied_tables' => $occupied,
                'available_tables' => $available,
                'occupancy_rate_pct' => $occupancyRate,
            ],
            evidence: [],
            scope: [],
            recommendedQuestions: [
                'Show restaurant table status',
                'Show dining room summary',
            ],
            recommendedActions: [
                'Monitor table turnover and kitchen order status during high occupancy.',
            ],
            hasCondition: $occupancyRate >= 75.0
        );
    }
}

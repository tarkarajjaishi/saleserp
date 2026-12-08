<?php

namespace Modules\AIAssistant\Services\Insights;

use Modules\AIAssistant\DTO\InsightDefinition;
use Modules\AIAssistant\Security\AssistantAccessContext;

class InsightRegistry
{
    /**
     * @var array<string, InsightDefinition>
     */
    private array $definitions = [];

    /**
     * @var array<string, string>
     */
    private array $aliases = [
        'receivables.overdue_concentration' => 'receivables.outstanding_concentration',
    ];

    public function __construct()
    {
        $this->registerDefaults();
    }

    /**
     * Register an insight definition.
     */
    public function register(InsightDefinition $definition): self
    {
        $this->definitions[$definition->key] = $definition;
        return $this;
    }

    /**
     * Register an alias pointing from an alias key to an existing key.
     */
    public function registerAlias(string $aliasKey, string $targetKey): self
    {
        $this->aliases[$aliasKey] = $targetKey;
        return $this;
    }

    /**
     * Get an insight definition by key or alias.
     */
    public function get(string $key): ?InsightDefinition
    {
        $resolvedKey = $this->aliases[$key] ?? $key;
        return $this->definitions[$resolvedKey] ?? null;
    }

    /**
     * Check if an insight is registered by key or alias.
     */
    public function has(string $key): bool
    {
        $resolvedKey = $this->aliases[$key] ?? $key;
        return isset($this->definitions[$resolvedKey]);
    }

    /**
     * Get all registered insight definitions.
     *
     * @return array<string, InsightDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * Get insights by specialist key ('supply', 'sales', 'finance', 'business', 'people', 'restaurant').
     *
     * @return array<string, InsightDefinition>
     */
    public function bySpecialist(string $specialist): array
    {
        $filtered = [];
        foreach ($this->definitions as $key => $def) {
            if ($def->specialist === $specialist) {
                $filtered[$key] = $def;
            }
        }
        return $filtered;
    }

    /**
     * Get insights by category.
     *
     * @return array<string, InsightDefinition>
     */
    public function byCategory(string $category): array
    {
        $filtered = [];
        foreach ($this->definitions as $key => $def) {
            if ($def->category === $category) {
                $filtered[$key] = $def;
            }
        }
        return $filtered;
    }

    /**
     * Check whether an insight is available to the given access context.
     * Strictly fail-closed.
     */
    public function isAvailable(string|InsightDefinition $insight, AssistantAccessContext $accessContext): bool
    {
        $definition = is_string($insight) ? $this->get($insight) : $insight;
        if (!$definition || !$definition->enabled) {
            return false;
        }

        // 1. Module requirement check
        if ($definition->moduleRequirement !== null) {
            if (config("aiassistant.modules.{$definition->moduleRequirement}") === false) {
                return false;
            }

            if (!$accessContext->isModuleAvailable($definition->moduleRequirement)) {
                return false;
            }
        }

        // 2. Permission check
        if (!empty($definition->requiredPermissions)) {
            $hasPermission = ($definition->permissionPolicy === 'any')
                ? $accessContext->hasAnyPermission($definition->requiredPermissions)
                : $accessContext->hasAllPermissions($definition->requiredPermissions);

            if (!$hasPermission) {
                return false;
            }
        }

        // 3. Warehouse policy check
        if ($definition->warehousePolicy === 'strict') {
            if ($accessContext->isRestrictedWarehouseAccess && empty($accessContext->allowedWarehouseIds)) {
                return false;
            }
        }

        // 4. Portal identity check (portal users cannot view operational business insights)
        if ($accessContext->isPortalUser) {
            return false;
        }

        return true;
    }

    /**
     * Get all insight definitions available to the given access context.
     *
     * @param AssistantAccessContext $accessContext
     * @return array<string, InsightDefinition>
     */
    public function available(AssistantAccessContext $accessContext): array
    {
        $result = [];
        foreach ($this->definitions as $key => $definition) {
            if ($this->isAvailable($definition, $accessContext)) {
                $result[$key] = $definition;
            }
        }
        return $result;
    }

    /**
     * Register core Phase 2 deterministic insights.
     */
    public function registerDefaults(): void
    {
        // 1. Inventory Intelligence (Abdul / supply)
        $this->register(new InsightDefinition(
            key: 'inventory.stockout_risk',
            specialist: 'supply',
            category: 'inventory',
            title: 'Stockout Risk Attention',
            description: 'Identifies actively selling products at risk of running out of stock based on recent sales velocity.',
            requiredPermissions: ['products-index', 'sales-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Inventory\StockoutRiskEvaluator::class,
            defaultParameters: [
                'lookback_days' => (int) config('aiassistant.insights.stockout_lookback_days', 30),
                'cover_warning_days' => (int) config('aiassistant.insights.stockout_cover_warning_days', 14),
                'limit' => 10,
            ],
            recommendedQuestions: ['Show low-stock products', 'What stock might run out']
        ));

        $this->register(new InsightDefinition(
            key: 'inventory.slow_moving',
            specialist: 'supply',
            category: 'inventory',
            title: 'Slow-Moving Inventory',
            description: 'Identifies products with stock on hand that have experienced low turnover in recent periods.',
            requiredPermissions: ['products-index', 'sales-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Inventory\SlowMovingStockEvaluator::class,
            defaultParameters: [
                'lookback_days' => (int) config('aiassistant.insights.slow_moving_days', 30),
                'limit' => 10,
            ],
            recommendedQuestions: ['Show slow-moving products', 'What stock might run out']
        ));

        $this->register(new InsightDefinition(
            key: 'inventory.dead_stock',
            specialist: 'supply',
            category: 'inventory',
            title: 'Dead Stock Attention',
            description: 'Identifies stagnant products with stock on hand and zero sales over 90+ days.',
            requiredPermissions: ['products-index', 'sales-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Inventory\DeadStockEvaluator::class,
            defaultParameters: [
                'dead_stock_days' => (int) config('aiassistant.insights.dead_stock_days', 90),
                'limit' => 10,
            ],
            recommendedQuestions: ['Show slow-moving products', 'Show products with dead stock']
        ));

        $this->register(new InsightDefinition(
            key: 'inventory.reorder_attention',
            specialist: 'supply',
            category: 'inventory',
            title: 'Reorder Attention',
            description: 'Identifies products at or below alert quantities with deterministic suggested replenishment levels.',
            requiredPermissions: ['products-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Inventory\ReorderAttentionEvaluator::class,
            defaultParameters: ['limit' => 10],
            recommendedQuestions: ['Show low-stock products', 'Show recent purchases']
        ));

        $this->register(new InsightDefinition(
            key: 'inventory.batch_expiry',
            specialist: 'supply',
            category: 'inventory',
            title: 'Batch Expiry Risk',
            description: 'Identifies product batches that are already expired or expiring within 30-90 days.',
            requiredPermissions: ['products-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Inventory\BatchExpiryEvaluator::class,
            defaultParameters: [
                'days_threshold' => (int) config('aiassistant.insights.expiry_warning_days', 30),
                'limit' => 15,
            ],
            recommendedQuestions: ['What batches are expiring soon', 'Show product batch stock']
        ));

        // 2. Sales Intelligence (Jason / sales)
        $this->register(new InsightDefinition(
            key: 'sales.period_comparison',
            specialist: 'sales',
            category: 'sales',
            title: 'Sales Period Comparison',
            description: 'Compares sales and order volume across equivalent periods to identify significant trends or declines.',
            requiredPermissions: ['sales-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Sales\SalesPeriodComparisonEvaluator::class,
            defaultParameters: [
                'period_days' => 7,
                'decline_threshold_percent' => (float) config('aiassistant.insights.sales_decline_threshold_pct', 15.0),
            ],
            recommendedQuestions: ['Show sales summary for this month', 'Compare sales with last week']
        ));

        $this->register(new InsightDefinition(
            key: 'sales.product_trend',
            specialist: 'sales',
            category: 'sales',
            title: 'Product Sales Trends',
            description: 'Tracks products experiencing the largest sales surges or declines across comparable periods.',
            requiredPermissions: ['sales-index', 'products-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Sales\SalesProductTrendEvaluator::class,
            defaultParameters: ['period_days' => 14, 'limit' => 5],
            recommendedQuestions: ['Show top selling products', 'Show slow-moving products']
        ));

        $this->register(new InsightDefinition(
            key: 'sales.inactive_customers',
            specialist: 'sales',
            category: 'sales',
            title: 'Inactive Customers Attention',
            description: 'Flags previously active customers with no purchases in the last 60+ days.',
            requiredPermissions: ['customers-index', 'sales-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Sales\InactiveCustomersEvaluator::class,
            defaultParameters: [
                'inactive_days' => (int) config('aiassistant.insights.inactive_customer_days', 60),
                'limit' => 10,
            ],
            recommendedQuestions: ['Show customer balances', 'Show sales summary for this month']
        ));

        // 3. Receivables & Payables Intelligence (Nora / finance)
        $this->register(new InsightDefinition(
            key: 'receivables.outstanding_concentration',
            specialist: 'finance',
            category: 'receivables',
            title: 'Receivable Exposure & Concentration',
            description: 'Analyzes outstanding customer receivables and top debt concentration using authoritative operational services.',
            requiredPermissions: ['customers-index', 'sales-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Finance\ReceivableConcentrationEvaluator::class,
            defaultParameters: ['limit' => 10],
            recommendedQuestions: ['Show customer balances', 'Show payment history']
        ));

        $this->register(new InsightDefinition(
            key: 'payables.supplier_due_attention',
            specialist: 'finance',
            category: 'payables',
            title: 'Supplier Payables Attention',
            description: 'Summarizes pending payables to suppliers using authoritative supplier due services.',
            requiredPermissions: ['suppliers-index', 'purchases-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Finance\SupplierDueAttentionEvaluator::class,
            defaultParameters: ['limit' => 10],
            recommendedQuestions: ['Show supplier dues', 'Show recent purchases']
        ));

        // 4. Expense Intelligence (Nora / finance)
        $this->register(new InsightDefinition(
            key: 'expenses.period_comparison',
            specialist: 'finance',
            category: 'expenses',
            title: 'Expense Movement & Category Spikes',
            description: 'Identifies unexpected overall or category-level expense increases against equivalent preceding periods.',
            requiredPermissions: ['expenses-index'],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Finance\ExpensePeriodComparisonEvaluator::class,
            defaultParameters: [
                'period_days' => 30,
                'increase_threshold_percent' => (float) config('aiassistant.insights.expense_increase_threshold_pct', 25.0),
                'min_absolute_increase' => 100.0,
            ],
            recommendedQuestions: ['Show expense summary for this month', 'Show recent expenses']
        ));

        // 5. Cross-Module Business Coordinator (Salama / business)
        $this->register(new InsightDefinition(
            key: 'business.attention_summary',
            specialist: 'business',
            category: 'business',
            title: 'Business Attention Summary',
            description: 'Consolidates all authorized specialist insights into an executive briefing with strict component-level security.',
            requiredPermissions: [],
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Business\BusinessAttentionSummaryEvaluator::class,
            defaultParameters: [],
            recommendedQuestions: ['What stock might run out', 'Show customer balances', 'Compare sales with last week']
        ));

        // 6. Optional Modules (Manufacturing, Restaurant, HR)
        $this->register(new InsightDefinition(
            key: 'manufacturing.production_attention',
            specialist: 'supply',
            category: 'manufacturing',
            title: 'Manufacturing Output & Attention',
            description: 'Monitors ongoing production orders and completed manufacturing output.',
            requiredPermissions: ['module.manufacturing.access', 'production-view'],
            permissionPolicy: 'any',
            moduleRequirement: 'manufacturing',
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Optional\ProductionAttentionEvaluator::class,
            recommendedQuestions: ['Show manufacturing summary']
        ));

        $this->register(new InsightDefinition(
            key: 'restaurant.table_occupancy',
            specialist: 'restaurant',
            category: 'restaurant',
            title: 'Dining Room Occupancy',
            description: 'Monitors table occupancy rates and active dining capacity.',
            requiredPermissions: ['module.restaurant.access', 'restaurant-table'],
            permissionPolicy: 'any',
            moduleRequirement: 'restaurant',
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Optional\RestaurantOccupancyEvaluator::class,
            recommendedQuestions: ['Show restaurant table status']
        ));

        $this->register(new InsightDefinition(
            key: 'people.attendance_summary',
            specialist: 'people',
            category: 'people',
            title: 'Staff Attendance Attention',
            description: 'Tracks daily staff attendance, unexpected absences, and punctuality.',
            requiredPermissions: ['employees-index', 'attendance'],
            permissionPolicy: 'any',
            moduleRequirement: null,
            evaluator: \Modules\AIAssistant\Services\Insights\Evaluators\Optional\StaffAttendanceEvaluator::class,
            recommendedQuestions: ['Show staff attendance for today']
        ));
    }
}

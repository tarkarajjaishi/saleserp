<?php

namespace Modules\AIAssistant\DTO;

use Closure;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;

final readonly class InsightDefinition
{
    /**
     * @param string $key Unique dot-notation identifier (e.g. 'inventory.stockout_risk')
     * @param string $specialist Specialist domain ('supply', 'sales', 'finance', 'business', 'people', 'restaurant')
     * @param string $category Category grouping ('inventory', 'sales', 'receivables', 'payables', 'expenses', 'business')
     * @param string $title Human-readable short title
     * @param string $description Detailed description of what condition this insight detects
     * @param array<string> $requiredPermissions SalePro permissions required to access this insight
     * @param string $permissionPolicy 'all' (fail-closed) or 'any'
     * @param string $warehousePolicy 'none', 'optional', 'strict'
     * @param string|null $moduleRequirement Specific module that must be operational
     * @param mixed $evaluator Class string, Closure, or InsightEvaluatorInterface instance
     * @param array<string, mixed> $defaultParameters Default parameters for evaluation
     * @param array<string> $recommendedQuestions Follow-up questions user can ask
     * @param array<string> $recommendedActions Recommended operational actions
     * @param bool $enabled Whether this insight is enabled in the system
     */
    public function __construct(
        public string $key,
        public string $specialist,
        public string $category,
        public string $title,
        public string $description = '',
        public array $requiredPermissions = [],
        public string $permissionPolicy = 'all',
        public string $warehousePolicy = 'optional',
        public ?string $moduleRequirement = null,
        public mixed $evaluator = null,
        public array $defaultParameters = [],
        public array $recommendedQuestions = [],
        public array $recommendedActions = [],
        public bool $enabled = true,
    ) {}
}

<?php

namespace Modules\AIAssistant\Contracts;

use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

interface InsightEvaluatorInterface
{
    /**
     * Evaluate the deterministic insight for the given access/warehouse context.
     *
     * @param AssistantAccessContext|WarehouseScope $context
     * @param array<string, mixed> $parameters
     * @return InsightResult|null Returns null if conditions are empty/unmet or if unapplicable.
     */
    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult;
}

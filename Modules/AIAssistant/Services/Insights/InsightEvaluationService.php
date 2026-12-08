<?php

namespace Modules\AIAssistant\Services\Insights;

use Closure;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\InsightDefinition;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class InsightEvaluationService
{
    public function __construct(
        private InsightRegistry $registry
    ) {}

    /**
     * Resolve the access context from either an AssistantAccessContext, WarehouseScope, or AssistantContextData.
     */
    private function resolveAccessContext(AssistantAccessContext|WarehouseScope|AssistantContextData $context): AssistantAccessContext
    {
        if ($context instanceof AssistantAccessContext) {
            return $context;
        }

        if ($context instanceof AssistantContextData) {
            return $context->resolveAccessContext();
        }

        // WarehouseScope fallback to current user access context
        return AssistantAccessContext::fromUser(auth()->user());
    }

    /**
     * Evaluate a single insight by key for the given context.
     * Strictly fail-closed if unauthorized or unapplicable.
     */
    public function evaluate(
        string $key,
        AssistantAccessContext|WarehouseScope|AssistantContextData $context,
        array $parameters = []
    ): ?InsightResult {
        $definition = $this->registry->get($key);
        if (!$definition || !$definition->enabled) {
            return null;
        }

        $accessContext = $this->resolveAccessContext($context);

        // Fail-closed authorization and module availability check
        if (!$this->registry->isAvailable($definition, $accessContext)) {
            return null;
        }

        $mergedParameters = array_merge($definition->defaultParameters, $parameters);

        $evaluator = $definition->evaluator;
        if (!$evaluator) {
            return null;
        }

        if (is_string($evaluator)) {
            $evaluatorInstance = app($evaluator);
            if ($evaluatorInstance instanceof InsightEvaluatorInterface) {
                return $evaluatorInstance->evaluate($context, $mergedParameters);
            }
            if (is_callable($evaluatorInstance)) {
                return $evaluatorInstance($context, $mergedParameters);
            }
        } elseif ($evaluator instanceof InsightEvaluatorInterface) {
            return $evaluator->evaluate($context, $mergedParameters);
        } elseif ($evaluator instanceof Closure || is_callable($evaluator)) {
            return $evaluator($context, $mergedParameters);
        }

        return null;
    }

    /**
     * Evaluate all available insights for a user context, optionally filtered by specialist.
     * Results are ordered deterministically by severity (critical -> warning -> attention -> info).
     *
     * @return array<InsightResult>
     */
    public function evaluateAll(
        AssistantAccessContext|WarehouseScope|AssistantContextData $context,
        ?string $specialist = null,
        bool $onlyActive = true,
        array $parameters = [],
        array $excludeKeys = ['business.attention_summary']
    ): array {
        $definitions = $specialist !== null
            ? $this->registry->bySpecialist($specialist)
            : $this->registry->all();

        $results = [];

        foreach ($definitions as $key => $definition) {
            if (in_array($key, $excludeKeys, true)) {
                continue;
            }

            $result = $this->evaluate($key, $context, $parameters);
            if ($result === null) {
                continue;
            }

            if ($onlyActive && !$result->hasCondition) {
                continue;
            }

            $results[] = $result;
        }

        // Sort by severity: critical -> warning -> attention -> info
        $severityWeight = [
            InsightSeverity::CRITICAL => 4,
            InsightSeverity::WARNING => 3,
            InsightSeverity::ATTENTION => 2,
            InsightSeverity::INFO => 1,
        ];

        usort($results, function (InsightResult $a, InsightResult $b) use ($severityWeight) {
            $weightA = $severityWeight[$a->severity] ?? 0;
            $weightB = $severityWeight[$b->severity] ?? 0;
            return $weightB <=> $weightA;
        });

        return $results;
    }
}

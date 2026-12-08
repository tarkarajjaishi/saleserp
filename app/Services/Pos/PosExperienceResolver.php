<?php

namespace App\Services\Pos;

final class PosExperienceResolver
{
    public const CLASSIC = 'classic';
    public const FAST_RETAIL = 'fast_retail';
    public const RESTAURANT = 'restaurant';

    private string $defaultRetailPresentation;

    public function __construct(?string $defaultRetailPresentation = null)
    {
        // Only the Fast Retail barcode/touch presentation preference remains
        // configurable. POS experience availability is not gated by .env.
        $configuredPresentation = strtolower(trim(
            $defaultRetailPresentation
                ?? (string) config('pos_nextgen.fast_retail.default_presentation', 'touch')
        ));
        $this->defaultRetailPresentation = in_array($configuredPresentation, ['barcode', 'touch'], true)
            ? $configuredPresentation
            : 'touch';
    }

    public function resolve(
        string $warehousePosType,
        string $currentWorkflow,
        ?string $requestedExperience,
        ?string $requestedPresentation,
        bool $canSwitch,
        bool $restaurantModuleAvailable,
        ?string $configuredDefaultExperience = null, // Legacy call compatibility; no longer used.
    ): PosExperienceDecision {
        $posType = $this->normalizePosType($warehousePosType);
        // Once Restaurant is disabled, a former restaurant/hybrid warehouse
        // operates as retail without changing its saved warehouse configuration.
        // Otherwise a retail default could wrongly resolve to Classic, even
        // though the effective commercial workflow is already retail.
        if (!$restaurantModuleAvailable) {
            $posType = 'regular';
        }
        $workflow = $this->normalizeWorkflow($currentWorkflow, $posType, $restaurantModuleAvailable);
        $available = [self::CLASSIC];

        // Layout availability follows the real warehouse and Restaurant module.
        // Only the operator's active workflow determines which layout can open.
        if (in_array($posType, ['regular', 'both'], true)) {
            $available[] = self::FAST_RETAIL;
        }
        if ($restaurantModuleAvailable && in_array($posType, ['restaurant', 'both'], true)) {
            $available[] = self::RESTAURANT;
        }

        // The commercial workflow comes from the warehouse, the explicit hybrid
        // workflow choice or the sale being resumed. A visual layout override
        // must never silently change that workflow.
        $workflowLayouts = $workflow === 'restaurant'
            ? [self::CLASSIC, self::RESTAURANT]
            : [self::CLASSIC, self::FAST_RETAIL];
        $requested = $this->normalizeExperience($requestedExperience);
        $allowed = array_values(array_intersect($available, $workflowLayouts));
        $fallbackReason = null;
        if ($requestedExperience !== null && !$canSwitch) {
            $fallbackReason = 'not_authorized';
        } elseif ($requestedExperience !== null && !in_array($requested, $allowed, true)) {
            $fallbackReason = 'incompatible_experience';
        }
        $defaultExperience = $workflow === 'retail' && $canSwitch && in_array(self::FAST_RETAIL, $allowed, true)
            ? self::FAST_RETAIL
            : self::CLASSIC;
        $experience = $requestedExperience === null
            ? $defaultExperience
            : ($canSwitch && in_array($requested, $allowed, true) ? $requested : self::CLASSIC);

        return new PosExperienceDecision(
            experience: $experience,
            workflow: $workflow,
            retailPresentation: $this->normalizePresentation($requestedPresentation),
            availableExperiences: $available,
            switchingAllowed: $canSwitch && count($available) > 1,
            fallbackReason: $fallbackReason,
        );
    }

    private function normalizeExperience(?string $experience): ?string
    {
        $experience = strtolower(trim((string) $experience));

        return in_array($experience, [self::CLASSIC, self::FAST_RETAIL, self::RESTAURANT], true)
            ? $experience
            : null;
    }

    private function normalizePresentation(?string $presentation): string
    {
        $presentation = strtolower(trim((string) $presentation));

        return in_array($presentation, ['barcode', 'touch'], true)
            ? $presentation
            : $this->defaultRetailPresentation;
    }

    private function normalizePosType(string $posType): string
    {
        $posType = strtolower(trim($posType));

        return in_array($posType, ['regular', 'restaurant', 'both'], true) ? $posType : 'regular';
    }

    private function normalizeWorkflow(
        string $workflow,
        string $posType,
        bool $restaurantModuleAvailable,
    ): string {
        if (!$restaurantModuleAvailable) {
            return 'retail';
        }

        if ($posType === 'restaurant') {
            return 'restaurant';
        }

        return $workflow === 'restaurant' && $posType === 'both' ? 'restaurant' : 'retail';
    }
}

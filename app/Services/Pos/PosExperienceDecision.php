<?php

namespace App\Services\Pos;

final readonly class PosExperienceDecision
{
    /**
     * @param  list<string>  $availableExperiences
     */
    public function __construct(
        public string $experience,
        public string $workflow,
        public string $retailPresentation,
        public array $availableExperiences,
        public bool $switchingAllowed,
        public ?string $fallbackReason = null,
    ) {}

    public function isNextGeneration(): bool
    {
        return $this->experience !== PosExperienceResolver::CLASSIC;
    }
}

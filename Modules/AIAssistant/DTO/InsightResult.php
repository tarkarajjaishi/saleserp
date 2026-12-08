<?php

namespace Modules\AIAssistant\DTO;

use InvalidArgumentException;
use JsonSerializable;

final readonly class InsightResult implements JsonSerializable
{
    use ValidatesJsonSafety;

    public function __construct(
        public string $key,
        public string $title,
        public string $summary,
        public string $severity = InsightSeverity::INFO,
        public string $category = 'general',
        public string $specialist = 'business',
        public array $metrics = [],
        public array $evidence = [],
        public array $scope = [],
        public ?string $generatedAt = null,
        public array $recommendedQuestions = [],
        public array $recommendedActions = [],
        public bool $hasCondition = true
    ) {
        if (!InsightSeverity::isValid($this->severity)) {
            throw new InvalidArgumentException("Invalid insight severity: {$this->severity}");
        }

        self::ensureJsonPayloadSafe($this->toArray());
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'summary' => $this->summary,
            'severity' => $this->severity,
            'category' => $this->category,
            'specialist' => $this->specialist,
            'metrics' => $this->metrics,
            'evidence' => $this->evidence,
            'scope' => $this->scope,
            'generated_at' => $this->generatedAt ?? now()->toIso8601String(),
            'recommended_questions' => $this->recommendedQuestions,
            'recommended_actions' => $this->recommendedActions,
            'has_condition' => $this->hasCondition,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}

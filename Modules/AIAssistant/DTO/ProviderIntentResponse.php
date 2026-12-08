<?php

namespace Modules\AIAssistant\DTO;

final readonly class ProviderIntentResponse
{
    public function __construct(
        public ?string $skill,
        public ?string $period = null,
        public ?int $limit = null,
        public bool $resolved = false,
        public ?string $reason = null,
        public ?string $provider = null,
        public ?string $model = null,
        public ?string $responseId = null,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
        public ?int $totalTokens = null
    ) {}
}

<?php

namespace Modules\AIAssistant\DTO;

final readonly class ProviderChatResponse
{
    public function __construct(
        public string $text,
        public string $provider,
        public ?string $model = null,
        public ?string $responseId = null,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
        public ?int $totalTokens = null,
        public array $metadata = []
    ) {}
}

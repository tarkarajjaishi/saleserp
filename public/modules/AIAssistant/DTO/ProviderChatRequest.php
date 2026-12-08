<?php

namespace Modules\AIAssistant\DTO;

final readonly class ProviderChatRequest
{
    public function __construct(
        public string $userPrompt,
        public array $saleProFacts,
        public ?string $agentName = null,
        public ?string $agentRole = null,
        public array $conversationHistory = []
    ) {}

    public function toProviderInput(): string
    {
        $payload = [
            'user_prompt' => $this->userPrompt,
            'agent' => array_filter([
                'name' => $this->agentName,
                'role' => $this->agentRole,
            ], fn ($value) => $value !== null && $value !== ''),
            'salepro_facts' => $this->saleProFacts,
            'conversation_history' => $this->conversationHistory,
        ];

        return json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }
}

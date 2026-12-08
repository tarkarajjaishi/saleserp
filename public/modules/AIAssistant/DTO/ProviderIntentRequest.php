<?php

namespace Modules\AIAssistant\DTO;

final readonly class ProviderIntentRequest
{
    /**
     * @param array<int, array{skill:string,specialty:string,description:string}> $candidateSkills
     * @param array<int, array{role:string,content:string}> $conversationHistory
     */
    public function __construct(
        public string $userPrompt,
        public array $candidateSkills,
        public array $conversationHistory = [],
        public ?string $agentName = null,
        public ?string $agentRole = null
    ) {}

    public function toProviderInput(): string
    {
        return json_encode([
            'task' => 'resolve_follow_up_intent',
            'user_prompt' => $this->userPrompt,
            'agent' => array_filter([
                'name' => $this->agentName,
                'role' => $this->agentRole,
            ], fn ($value) => $value !== null && $value !== ''),
            'candidate_skills' => $this->candidateSkills,
            'conversation_history' => $this->conversationHistory,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}

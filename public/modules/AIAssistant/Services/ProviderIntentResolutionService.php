<?php

namespace Modules\AIAssistant\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\AIAssistant\DTO\ProviderIntentRequest;
use Modules\AIAssistant\Entities\AIAssistantAgent;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Throwable;

class ProviderIntentResolutionService
{
    private const PERIODS = [
        'today',
        'yesterday',
        'this_week',
        'last_week',
        'this_month',
        'last_month',
    ];

    public function __construct(
        private AIProviderRegistry $registry,
        private AIProviderSettingResolver $settingResolver,
        private SkillRegistry $skillRegistry,
        private AgentService $agentService
    ) {}

    /**
     * Resolve only ambiguous/unmatched conversational follow-ups.
     *
     * The provider receives a pre-authorized candidate-skill catalog and bounded
     * conversation text. The returned plan is then validated again locally.
     */
    public function resolve(
        string $prompt,
        User $user,
        AssistantAccessContext $accessContext,
        ?AIAssistantAgent $agent = null,
        array $conversationHistory = []
    ): ?array {
        if (!(bool) config('aiassistant.providers.intent_resolution_enabled', true)) {
            return null;
        }

        if (empty($conversationHistory)) {
            return null;
        }

        $setting = $this->settingResolver->enabledForCurrentTenant();
        if (!$setting || empty($setting->api_key) || !$this->registry->has($setting->provider)) {
            return null;
        }

        $candidates = $this->authorizedCandidates($accessContext, $agent);
        if (empty($candidates)) {
            return null;
        }

        try {
            $provider = $this->registry->get($setting->provider);
            $result = $provider->resolveIntent(
                new ProviderIntentRequest(
                    userPrompt: mb_substr(strip_tags($prompt), 0, 2000),
                    candidateSkills: $candidates,
                    conversationHistory: $this->safeHistory($conversationHistory),
                    agentName: $agent?->name,
                    agentRole: $agent?->department
                ),
                $setting
            );

            if (!$result->resolved || !$result->skill) {
                return null;
            }

            $candidateKeys = array_column($candidates, 'skill');
            if (!in_array($result->skill, $candidateKeys, true)) {
                Log::warning('AI Assistant provider returned non-candidate intent', [
                    'user_id' => $user->id,
                    'provider' => $setting->provider,
                    'skill' => $result->skill,
                ]);
                return null;
            }

            $parameters = [];
            if ($result->period && in_array($result->period, self::PERIODS, true)) {
                $parameters['date_range'] = $this->dateRangeFor($result->period);
            }

            if ($result->limit !== null) {
                $parameters['limit'] = max(1, min(50, (int) $result->limit));
            }

            return [
                'skill' => $result->skill,
                'parameters' => $parameters,
                'provider' => $result->provider,
                'provider_model' => $result->model,
                'provider_response_id' => $result->responseId,
            ];
        } catch (Throwable $e) {
            Log::warning('AI Assistant provider intent resolution failed; deterministic parsing preserved', [
                'user_id' => $user->id,
                'provider' => $setting->provider,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function authorizedCandidates(AssistantAccessContext $accessContext, ?AIAssistantAgent $agent): array
    {
        $candidates = [];

        foreach ($this->skillRegistry->allDefinitions() as $definition) {
            if (!$definition->futureLlmToolEligible) {
                continue;
            }

            $availability = $this->skillRegistry->checkAvailability($definition, $accessContext);
            if (!$availability->isAvailable) {
                continue;
            }

            if ($agent && !$this->agentService->canExecuteSkill($agent, $definition->skillId, $accessContext)) {
                continue;
            }

            $candidates[] = [
                'skill' => $definition->skillId,
                'specialty' => $definition->specialty,
                'description' => mb_substr(strip_tags($definition->description), 0, 500),
            ];
        }

        return array_values($candidates);
    }

    private function safeHistory(array $history): array
    {
        $safe = [];
        $limit = max(1, min(12, (int) config('aiassistant.providers.intent_history_messages', 6)));

        foreach (array_slice($history, -$limit) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $role = $item['role'] ?? null;
            $content = $item['content'] ?? null;
            if (!in_array($role, ['user', 'assistant'], true) || !is_string($content)) {
                continue;
            }

            $safe[] = [
                'role' => $role,
                'content' => mb_substr(strip_tags($content), 0, 1500),
            ];
        }

        return $safe;
    }

    private function dateRangeFor(string $period): array
    {
        return match ($period) {
            'today' => [
                'period' => 'today',
                'start_date' => Carbon::today()->toDateString(),
                'end_date' => Carbon::today()->toDateString(),
            ],
            'yesterday' => [
                'period' => 'yesterday',
                'start_date' => Carbon::yesterday()->toDateString(),
                'end_date' => Carbon::yesterday()->toDateString(),
            ],
            'this_week' => [
                'period' => 'this_week',
                'start_date' => Carbon::now()->startOfWeek()->toDateString(),
                'end_date' => Carbon::now()->endOfWeek()->toDateString(),
            ],
            'last_week' => [
                'period' => 'last_week',
                'start_date' => Carbon::now()->subWeek()->startOfWeek()->toDateString(),
                'end_date' => Carbon::now()->subWeek()->endOfWeek()->toDateString(),
            ],
            'this_month' => [
                'period' => 'this_month',
                'start_date' => Carbon::now()->startOfMonth()->toDateString(),
                'end_date' => Carbon::now()->endOfMonth()->toDateString(),
            ],
            'last_month' => [
                'period' => 'last_month',
                'start_date' => Carbon::now()->subMonth()->startOfMonth()->toDateString(),
                'end_date' => Carbon::now()->subMonth()->endOfMonth()->toDateString(),
            ],
            default => [],
        };
    }
}

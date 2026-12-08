<?php

namespace Modules\AIAssistant\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\DTO\ProviderChatRequest;
use Modules\AIAssistant\Entities\AIAssistantAgent;
use Modules\AIAssistant\Entities\AIUsageLog;
use Throwable;

class ExternalReasoningService
{
    public function __construct(
        private AIProviderRegistry $registry,
        private AIProviderSettingResolver $settingResolver
    ) {}

    public function enhance(
        string $prompt,
        AssistantResponseData $structuredResponse,
        User $user,
        ?AIAssistantAgent $agent = null,
        array $conversationHistory = []
    ): AssistantResponseData {
        if (!$this->shouldEnhance($structuredResponse)) {
            return $structuredResponse;
        }

        $setting = $this->settingResolver->enabledForCurrentTenant();
        if (!$setting || !$this->registry->has($setting->provider) || empty($setting->api_key)) {
            return $structuredResponse;
        }

        $provider = $this->registry->get($setting->provider);
        $tenantId = function_exists('tenant') && tenant('id') ? (string) tenant('id') : null;

        try {
            $providerResponse = $provider->chat(
                new ProviderChatRequest(
                    userPrompt: $prompt,
                    saleProFacts: $this->safeFacts($structuredResponse),
                    agentName: $agent?->name,
                    agentRole: $agent?->department,
                    conversationHistory: $this->safeHistory($conversationHistory)
                ),
                $setting
            );

            $this->logUsage(
                tenantId: $tenantId,
                userId: $user->id,
                provider: $providerResponse->provider,
                skill: $structuredResponse->resolveSkill(),
                status: 'success',
                inputTokens: $providerResponse->inputTokens,
                outputTokens: $providerResponse->outputTokens,
                totalTokens: $providerResponse->totalTokens
            );

            return new AssistantResponseData(
                textSummary: $providerResponse->text,
                responseType: $structuredResponse->responseType,
                cards: $structuredResponse->cards,
                table: $structuredResponse->table,
                links: $structuredResponse->links,
                warnings: $structuredResponse->warnings,
                errors: $structuredResponse->errors,
                metadata: array_merge($structuredResponse->metadata, [
                    'provider_enhanced' => true,
                    'provider' => $providerResponse->provider,
                    'provider_model' => $providerResponse->model,
                    'provider_response_id' => $providerResponse->responseId,
                ]),
                status: $structuredResponse->status,
                skill: $structuredResponse->skill,
                specialist: $structuredResponse->specialist,
                suggestedFollowups: $structuredResponse->suggestedFollowups
            );
        } catch (Throwable $e) {
            Log::warning('AI Assistant external provider failed; structured response preserved', [
                'user_id' => $user->id,
                'tenant_id' => $tenantId,
                'provider' => $setting->provider,
                'skill' => $structuredResponse->resolveSkill(),
                'error' => $e->getMessage(),
            ]);

            $this->logUsage(
                tenantId: $tenantId,
                userId: $user->id,
                provider: $setting->provider,
                skill: $structuredResponse->resolveSkill(),
                status: 'failed',
                errorMessage: mb_substr($e->getMessage(), 0, 1000)
            );

            return $structuredResponse;
        }
    }

    private function shouldEnhance(AssistantResponseData $response): bool
    {
        if ($response->responseType === 'error' || !empty($response->errors)) {
            return false;
        }

        return !in_array($response->resolveStatus(), [
            'permission_denied',
            'module_disabled',
            'unsupported_scope',
            'accounting_not_authoritative',
            'error',
        ], true);
    }

    private function safeFacts(AssistantResponseData $response): array
    {
        $canonical = $response->toCanonical();

        return [
            'skill' => $canonical['skill'],
            'status' => $canonical['status'],
            'specialist' => $canonical['specialist'],
            'summary' => $canonical['summary'],
            'metrics' => array_slice($canonical['metrics'], 0, 20),
            'rows' => array_slice($canonical['rows'], 0, 50),
            'context' => $this->filterContext($canonical['context']),
            'availability' => $canonical['availability'],
        ];
    }

    private function filterContext(array $context): array
    {
        $blockedFragments = ['api_key', 'token', 'secret', 'password', 'credential'];

        return array_filter(
            $context,
            function ($value, $key) use ($blockedFragments) {
                $normalized = strtolower((string) $key);
                foreach ($blockedFragments as $fragment) {
                    if (str_contains($normalized, $fragment)) {
                        return false;
                    }
                }

                return is_null($value) || is_scalar($value) || is_array($value);
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    private function safeHistory(array $history): array
    {
        $safe = [];
        foreach (array_slice($history, -8) as $item) {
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
                'content' => mb_substr(strip_tags($content), 0, 2000),
            ];
        }

        return $safe;
    }

    private function logUsage(
        ?string $tenantId,
        ?int $userId,
        ?string $provider,
        ?string $skill,
        string $status,
        ?int $inputTokens = null,
        ?int $outputTokens = null,
        ?int $totalTokens = null,
        ?string $errorMessage = null
    ): void {
        try {
            if (!Schema::hasTable('ai_usage_logs')) {
                return;
            }

            AIUsageLog::create([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'provider' => $provider,
                'skill_key' => $skill,
                'request_type' => 'provider',
                'prompt_tokens' => $inputTokens,
                'completion_tokens' => $outputTokens,
                'total_tokens' => $totalTokens,
                'estimated_cost' => null,
                'status' => $status,
                'error_message' => $errorMessage,
            ]);
        } catch (Throwable $e) {
            Log::debug('AI Assistant usage logging failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}

<?php

namespace Modules\AIAssistant\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\AIAssistant\DTO\AssistantContextData;
use Modules\AIAssistant\DTO\AssistantMessageData;
use Modules\AIAssistant\DTO\AssistantResponseData;
use Modules\AIAssistant\Entities\AIAssistantAgent;
use Modules\AIAssistant\Entities\AIConversation;
use Modules\AIAssistant\Entities\AIMessage;

class AssistantExecutionService
{
    public function __construct(
        private AssistantOrchestrator $orchestrator,
        private ExternalReasoningService $externalReasoning,
        private ProviderIntentResolutionService $providerIntentResolution
    ) {}

    /**
     * Executes the prompt without persisting any conversation.
     * Used by the generic /prompt endpoint.
     */
    public function execute(
        string $prompt,
        User $user,
        array $pageContext = [],
        ?AIAssistantAgent $agent = null,
        ?array $intentOverride = null
    ): AssistantResponseData {
        $accessContext = \Modules\AIAssistant\Security\AssistantAccessContext::fromUser($user, $pageContext);
        $agentService = app(AgentService::class);
        $agent ??= $agentService->resolveAuthorizedAgent($user, null, $accessContext, $prompt, requireExplicitSelection: true);

        $parser = new StructuredIntentParser();
        $parseResult = $parser->parse($prompt, $accessContext);

        if ($intentOverride !== null && !empty($intentOverride['skill'])) {
            $overrideSkill = (string) $intentOverride['skill'];
            $parseResult['skill'] = $overrideSkill;
            $parseResult['parameters'] = array_merge(
                $parseResult['parameters'],
                is_array($intentOverride['parameters'] ?? null) ? $intentOverride['parameters'] : []
            );
        }

        if (!$parseResult['is_authorized']) {
            $userMessage = $parseResult['unauthorized_message'] ?? __('db.ai_assistant_permission_denied');
            return new AssistantResponseData(
                textSummary: $userMessage,
                responseType: 'error',
                errors: [$userMessage],
                metadata: [
                    'failed_closed' => true,
                    'reason_code' => 'UNAUTHORIZED_PARAMETER',
                    'status' => 'permission_denied',
                ]
            );
        }

        // Agent capability constrains intent routing:
        // A specialist cannot execute skills outside their authoritative capability.
        if ($parseResult['skill'] !== null && $agent !== null) {
            if (!$agentService->canExecuteSkill($agent, $parseResult['skill'], $accessContext)) {
                $userMessage = $agentService->getRedirectionResponse($agent, $parseResult['skill']);
                return new AssistantResponseData(
                    textSummary: $userMessage,
                    responseType: 'text',
                    metadata: [
                        'status' => 'redirected_capability',
                        'agent_id' => $agent->id,
                        'agent_name' => $agent->name,
                        'specialist_key' => $agent->capability_key,
                        'requested_skill' => $parseResult['skill'],
                    ]
                );
            }
        }

        if ($parseResult['clarification_needed']) {
            return new AssistantResponseData(
                textSummary: $parseResult['clarification_message'] ?? 'Please clarify your request.',
                responseType: 'card',
                metadata: [
                    'status' => 'clarification_required',
                    'clarification_choices' => $parseResult['clarification_choices'],
                ]
            );
        }

        if (!empty($parseResult['parameters']['warehouse_id'])) {
            $pageContext['warehouse_id'] = $parseResult['parameters']['warehouse_id'];
            $accessContext = \Modules\AIAssistant\Security\AssistantAccessContext::fromUser($user, $pageContext);
        }

        $businessContext = $accessContext->toBusinessContext();
        $businessContext['parsed_parameters'] = $parseResult['parameters'];
        if ($parseResult['skill'] !== null) {
            $businessContext['parsed_skill'] = $parseResult['skill'];
        }

        $message = new AssistantMessageData('user', $prompt);
        $context = new AssistantContextData(
            tenantId: $accessContext->tenantId,
            userId: $user->id,
            businessContext: $businessContext,
            accessContext: $accessContext
        );

        return $this->orchestrator->executeStructured($message, $context);
    }

    /**
     * Execute a conversation turn, optionally enhance it with the configured
     * external provider, then persist both messages in one short transaction.
     *
     * Important: the external network request is intentionally executed outside
     * the DB transaction so a slow provider never holds SalePro DB locks open.
     *
     * @return array{conversation: AIConversation, response: AssistantResponseData}
     */
    public function executeAndPersist(
        string $prompt,
        User $user,
        ?AIConversation $conversation = null,
        ?string $displayPrompt = null,
        array $pageContext = [],
        ?int $agentId = null,
        ?string $specialistKey = null
    ): array {
        $tenantId = function_exists('tenant') && tenant('id') ? (string) tenant('id') : null;
        $persistedPrompt = $displayPrompt ?: $prompt;
        $accessContext = \Modules\AIAssistant\Security\AssistantAccessContext::fromUser($user, $pageContext);

        if ($conversation !== null) {
            $actualTenantId = $conversation->tenant_id !== null ? (string) $conversation->tenant_id : null;
            if ((int) $conversation->user_id !== (int) $user->id || $actualTenantId !== $tenantId) {
                abort(404);
            }
        }

        // Resolve and authorize the persona before any provider request is made.
        $targetAgentId = $agentId ?? $conversation?->agent_id;
        $agentService = app(AgentService::class);
        $agent = $agentService->resolveAuthorizedAgent(
            $user,
            $targetAgentId,
            $accessContext,
            $prompt,
            requireExplicitSelection: true
        );

        if ($targetAgentId !== null && $agent === null) {
            abort(403, 'The selected AI persona is unauthorized or unavailable for your account.');
        }

        $resolvedAgentId = $agent?->id;
        $authoritativeSpecialistKey = $agent?->capability_key;

        // History is always loaded from the already-authorized conversation and
        // is bounded before it can leave SalePro.
        $history = $conversation ? $this->recentConversationHistory($conversation) : [];

        // Phase 3C: only unresolved follow-up turns may ask the configured provider
        // to select from a pre-authorized SalePro skill catalog. The returned plan
        // is validated locally and still executed through deterministic SalePro code.
        $intentOverride = null;
        $localParse = (new StructuredIntentParser())->parse($prompt, $accessContext);
        if ($conversation !== null && $localParse['skill'] === null) {
            $intentOverride = $this->providerIntentResolution->resolve(
                prompt: $prompt,
                user: $user,
                accessContext: $accessContext,
                agent: $agent,
                conversationHistory: $history
            );
        }

        // Deterministic SalePro execution remains the source of truth.
        $structuredResponse = $this->execute($prompt, $user, $pageContext, $agent, $intentOverride);

        // Optional provider reasoning may improve explanation/conversation, but
        // receives only the scoped structured result and bounded history.
        $response = $this->externalReasoning->enhance(
            prompt: $persistedPrompt,
            structuredResponse: $structuredResponse,
            user: $user,
            agent: $agent,
            conversationHistory: $history
        );

        $providerEnhanced = (bool) ($response->metadata['provider_enhanced'] ?? false);
        $conversationProvider = $providerEnhanced
            ? (string) ($response->metadata['provider'] ?? 'provider')
            : 'structured';
        $conversationMode = $providerEnhanced ? 'provider_enhanced' : 'structured';

        return DB::transaction(function () use (
            $conversation,
            $tenantId,
            $user,
            $persistedPrompt,
            $resolvedAgentId,
            $authoritativeSpecialistKey,
            $agent,
            $response,
            $conversationProvider,
            $conversationMode
        ) {
            if ($conversation !== null) {
                // Re-resolve inside the persistence transaction in case the
                // conversation was deleted or ownership changed meanwhile.
                $conversation = AIConversation::forUserAndTenant($user->id, $tenantId)
                    ->lockForUpdate()
                    ->findOrFail($conversation->id);

                if ($resolvedAgentId) {
                    $conversation->agent_id = $resolvedAgentId;
                }
                if ($authoritativeSpecialistKey) {
                    $conversation->specialist_key = $authoritativeSpecialistKey;
                }
            } else {
                $title = mb_substr($persistedPrompt, 0, 100);

                $conversation = AIConversation::create([
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'agent_id' => $resolvedAgentId,
                    'specialist_key' => $authoritativeSpecialistKey,
                    'provider' => $conversationProvider,
                    'mode' => $conversationMode,
                    'title' => $title ?: __('db.ai_assistant_new_conversation'),
                ]);
            }

            AIMessage::create([
                'conversation_id' => $conversation->id,
                'role' => 'user',
                'content' => $persistedPrompt,
                'response_type' => 'text',
                'metadata' => [],
            ]);

            AIMessage::create([
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => $response->textSummary,
                'response_type' => $response->responseType,
                'metadata' => [
                    'cards' => $response->cards,
                    'table' => $response->table,
                    'warnings' => $response->warnings,
                    'errors' => $response->errors,
                    'links' => $response->links,
                    'metadata' => $response->metadata,
                    'skill' => $response->metadata['skill'] ?? $response->skill,
                    'agent_id' => $resolvedAgentId,
                    'specialist_key' => $authoritativeSpecialistKey,
                    'agent_name' => $agent?->name,
                    'provider_enhanced' => (bool) ($response->metadata['provider_enhanced'] ?? false),
                    'provider' => $response->metadata['provider'] ?? null,
                    'provider_model' => $response->metadata['provider_model'] ?? null,
                ],
            ]);

            $conversation->provider = $conversationProvider;
            $conversation->mode = $conversationMode;
            $conversation->save();

            return [
                'conversation' => $conversation,
                'response' => $response,
            ];
        });
    }

    /**
     * Return only the recent same-conversation user/assistant text required for
     * conversational continuity. No other user's or tenant's history is queried.
     */
    private function recentConversationHistory(AIConversation $conversation): array
    {
        $limit = max(0, min(20, (int) config('aiassistant.providers.history_messages', 8)));
        if ($limit === 0) {
            return [];
        }

        return $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->select('role', 'content', 'id')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->map(fn (AIMessage $message) => [
                'role' => (string) $message->role,
                'content' => mb_substr(strip_tags((string) $message->content), 0, 2000),
            ])
            ->values()
            ->all();
    }
}

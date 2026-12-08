<?php

namespace Modules\AIAssistant\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\AIAssistant\Entities\AIAssistantAgent;
use Modules\AIAssistant\Security\AssistantAccessContext;

class AgentService
{
    public function __construct(
        private AgentCapabilityRegistry $capabilityRegistry
    ) {}

    /**
     * Retrieve all agents accessible to the current access context.
     * Strictly verifies business module availability and user permissions.
     *
     * @param AssistantAccessContext $context
     * @param bool $includeDisabled If true, includes disabled agents (for admin management)
     * @return Collection<int, AIAssistantAgent>
     */
    public function getAgentsForUser(AssistantAccessContext $context, bool $includeDisabled = false): Collection
    {
        $this->ensureDefaultAgents();

        $query = AIAssistantAgent::query();
        if (!$includeDisabled) {
            $query->activeResponder();
        }

        $agents = $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();

        // Filter agents by business availability and user authorization
        $filtered = $agents->filter(function (AIAssistantAgent $agent) use ($context, $includeDisabled) {
            $key = $agent->capability_key;

            // 1. Module must be active for this business
            if (!AgentCapabilityRegistry::isAvailableForBusiness($key)) {
                return false;
            }

            // In admin management view, show all business-valid agents even if current user is inspecting
            if ($includeDisabled && $context->isSuperAdminOrOwner()) {
                return true;
            }

            // 2. User must have permission to access this capability
            return AgentCapabilityRegistry::isAccessibleForUser($key, $context);
        });

        return new Collection($filtered->values());
    }

    /**
     * Resolve the authoritative agent for execution.
     * Enforces: exists, not soft-deleted, active, tenant match, business module enabled, user authorized.
     * If an explicit agentId was provided and fails any check, returns null (fail-closed, never forged).
     * If agentId is null, extracts name from prompt or resolves to accessible default (business / first available).
     */
    public function resolveAuthorizedAgent(
        ?User $user,
        ?int $agentId,
        AssistantAccessContext $accessContext,
        ?string $prompt = null,
        bool $requireExplicitSelection = false
    ): ?AIAssistantAgent {
        $this->ensureDefaultAgents();

        // 1. If explicit agent_id was supplied by client:
        if ($agentId !== null) {
            $agent = AIAssistantAgent::whereNull('deleted_at')->find($agentId);
            if (!$agent || !$agent->isAuthoritativeActive()) {
                return null;
            }

            // Tenant isolation
            $tenantId = function_exists('tenant') && tenant('id') ? (string) tenant('id') : '';
            $agentTenant = (string) ($agent->tenant_id ?? '');
            if ($agentTenant !== '' && $tenantId !== '' && $agentTenant !== $tenantId) {
                return null;
            }

            // Business module availability check
            if (!AgentCapabilityRegistry::isAvailableForBusiness($agent->capability_key)) {
                return null;
            }

            // User authorization check
            if (!AgentCapabilityRegistry::isAccessibleForUser($agent->capability_key, $accessContext)) {
                return null;
            }

            return $agent;
        }

        // 2. If prompt starts with an active agent's name:
        if ($prompt !== null && trim($prompt) !== '') {
            $normalizedPrompt = strtolower(trim($prompt));
            $availableAgents = $this->getAgentsForUser($accessContext, false);

            foreach ($availableAgents as $availableAgent) {
                $nameLower = strtolower($availableAgent->name);
                if (
                    str_starts_with($normalizedPrompt, "{$nameLower},") ||
                    str_starts_with($normalizedPrompt, "{$nameLower} ") ||
                    str_starts_with($normalizedPrompt, "ask {$nameLower} ")
                ) {
                    return $availableAgent;
                }
            }
        }

        if ($requireExplicitSelection) {
            return null;
        }

        // 3. Default fallback: resolve active 'business' agent if accessible to user
        if (AgentCapabilityRegistry::isAccessibleForUser('business', $accessContext)) {
            $businessAgent = AIAssistantAgent::activeResponder()
                ->where('capability_key', 'business')
                ->whereNull('deleted_at')
                ->first();
            if ($businessAgent) {
                return $businessAgent;
            }
        }

        // 4. Otherwise, return the first accessible agent for this user
        return $this->getAgentsForUser($accessContext, false)->first();
    }

    /**
     * Check if the given agent can execute the specified skill.
     * Agent capability constrains intent routing:
     * - Business manager (Salama) can run business skills and authorized cross-module summary skills.
     * - Specialized agents (Jason, Abdul, Nora, etc.) can ONLY run skills owned by their capability.
     */
    public function canExecuteSkill(
        AIAssistantAgent $agent,
        string $skillKey,
        AssistantAccessContext $context
    ): bool {
        $capKey = $agent->capability_key;

        // 1. If agent is Business Manager:
        if ($capKey === 'business') {
            $businessSkills = AgentCapabilityRegistry::skillsForCapability('business');
            if (in_array($skillKey, $businessSkills, true)) {
                return true;
            }

            // Cross-module summary skills permitted to Business Manager
            if (in_array($skillKey, AgentCapabilityRegistry::BUSINESS_CROSS_SUMMARY_SKILLS, true)) {
                // Must still verify user is authorized for the underlying skill/domain
                $owningCap = AgentCapabilityRegistry::getOwningCapability($skillKey);
                if ($owningCap && !AgentCapabilityRegistry::isAccessibleForUser($owningCap, $context)) {
                    return false;
                }
                return true;
            }

            return false;
        }

        // 2. For specialized agents: strictly constrained to skills owned by that capability
        $allowedSkills = AgentCapabilityRegistry::skillsForCapability($capKey);
        return in_array($skillKey, $allowedSkills, true);
    }

    /**
     * Generate a friendly deterministic redirection response when an out-of-capability prompt is sent to an agent.
     */
    public function getRedirectionResponse(AIAssistantAgent $agent, string $requestedSkillKey): string
    {
        $owningCapKey = AgentCapabilityRegistry::getOwningCapability($requestedSkillKey);
        $owningCap = $owningCapKey ? AgentCapabilityRegistry::get($owningCapKey) : null;
        $targetDept = $owningCap['department'] ?? 'that department';
        $agentDept = $agent->department;

        return "{$agent->name} handles {$agentDept}. Choose your {$targetDept} agent for this request.";
    }

    /**
     * Find agent by ID.
     */
    public function getAgent(int $id): ?AIAssistantAgent
    {
        return AIAssistantAgent::whereNull('deleted_at')->find($id);
    }

    /**
     * Create a new agent profile.
     * Enforces capability validation, business module availability, and single active agent policy.
     *
     * @param array<string, mixed> $data
     * @param User|null $creator
     * @return AIAssistantAgent
     * @throws InvalidArgumentException
     */
    public function createAgent(array $data, ?User $creator = null): AIAssistantAgent
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Agent name is required.');
        }

        $capabilityKey = strtolower(trim((string) ($data['capability_key'] ?? '')));
        $capability = AgentCapabilityRegistry::get($capabilityKey);
        if (!$capability) {
            throw new InvalidArgumentException("Invalid capability profile [{$capabilityKey}].");
        }

        if (!AgentCapabilityRegistry::isAvailableForBusiness($capabilityKey)) {
            $dept = $capability['department'] ?? $capabilityKey;
            throw new InvalidArgumentException("The [{$dept}] capability is not available for this business because its module is disabled or uninstalled.");
        }

        $isEnabled = isset($data['is_enabled']) ? (bool) $data['is_enabled'] : true;
        $avatar = !empty($data['avatar']) ? trim((string) $data['avatar']) : ($capability['default_avatar'] ?? 'dripicons-user');
        $description = isset($data['description']) ? trim((string) $data['description']) : null;
        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : (int) ($capability['sort_order'] ?? 10);
        $tenantId = $creator?->tenant_id ?? (function_exists('tenant') && tenant('id') ? (string) tenant('id') : '');

        return DB::transaction(function () use ($name, $capabilityKey, $capability, $isEnabled, $avatar, $description, $sortOrder, $creator, $tenantId) {
            // Prevent duplicate active agents for the same capability profile
            if ($isEnabled && Schema::hasTable('ai_assistant_active_agents')) {
                $existingActive = DB::table('ai_assistant_active_agents')
                    ->where('tenant_id', $tenantId)
                    ->where('capability_key', $capabilityKey)
                    ->lockForUpdate()
                    ->first();

                if ($existingActive) {
                    $existing = AIAssistantAgent::find($existingActive->agent_id);
                    $dept = $capability['department'] ?? $capabilityKey;
                    $existingName = $existing ? $existing->name : 'another agent';
                    throw new InvalidArgumentException("An active agent already exists for the [{$dept}] department ({$existingName}). Please rename or edit the existing agent.");
                }
            }

            $agent = AIAssistantAgent::create([
                'name' => $name,
                'capability_key' => $capabilityKey,
                'description' => $description,
                'avatar' => $avatar,
                'is_enabled' => $isEnabled,
                'sort_order' => $sortOrder,
                'created_by' => $creator?->id,
                'tenant_id' => $tenantId !== '' ? $tenantId : null,
            ]);

            if ($isEnabled && Schema::hasTable('ai_assistant_active_agents')) {
                DB::table('ai_assistant_active_agents')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'capability_key' => $capabilityKey],
                    ['agent_id' => $agent->id, 'updated_at' => now(), 'created_at' => now()]
                );
            }

            return $agent;
        });
    }

    /**
     * Update an existing agent profile.
     *
     * @param AIAssistantAgent $agent
     * @param array<string, mixed> $data
     * @return AIAssistantAgent
     * @throws InvalidArgumentException
     */
    public function updateAgent(AIAssistantAgent $agent, array $data): AIAssistantAgent
    {
        return DB::transaction(function () use ($agent, $data) {
            // Lock agent row
            AIAssistantAgent::where('id', $agent->id)->lockForUpdate()->first();

            $newKey = $agent->capability_key;
            $tenantId = (string) ($agent->tenant_id ?? '');
            if (isset($data['name'])) {
                $name = trim((string) $data['name']);
                if ($name === '') {
                    throw new InvalidArgumentException('Agent name cannot be empty.');
                }
                $agent->name = $name;
            }

            if (isset($data['capability_key'])) {
                $targetKey = strtolower(trim((string) $data['capability_key']));
                if ($targetKey !== $agent->capability_key) {
                    $capability = AgentCapabilityRegistry::get($targetKey);
                    if (!$capability) {
                        throw new InvalidArgumentException("Invalid capability profile [{$targetKey}].");
                    }

                    if (!AgentCapabilityRegistry::isAvailableForBusiness($targetKey)) {
                        $dept = $capability['department'] ?? $targetKey;
                        throw new InvalidArgumentException("The [{$dept}] capability is not available for this business.");
                    }

                    // If currently active, check that no other active agent holds this new capability
                    if ($agent->isAuthoritativeActive() && Schema::hasTable('ai_assistant_active_agents')) {
                        $existingActive = DB::table('ai_assistant_active_agents')
                            ->where('tenant_id', $tenantId)
                            ->where('capability_key', $targetKey)
                            ->where('agent_id', '!=', $agent->id)
                            ->lockForUpdate()
                            ->first();

                        if ($existingActive) {
                            $existing = AIAssistantAgent::find($existingActive->agent_id);
                            $dept = $capability['department'] ?? $targetKey;
                            $existingName = $existing ? $existing->name : 'another agent';
                            throw new InvalidArgumentException("Another active agent already exists for the [{$dept}] department ({$existingName}).");
                        }
                    }

                    $newKey = $targetKey;
                    $agent->capability_key = $newKey;
                }
            }

            if (array_key_exists('description', $data)) {
                $agent->description = $data['description'] !== null ? trim((string) $data['description']) : null;
            }

            if (isset($data['avatar'])) {
                $agent->avatar = trim((string) $data['avatar']);
            }

            $newEnabled = $agent->is_enabled;
            if (isset($data['is_enabled'])) {
                $newEnabled = (bool) $data['is_enabled'];
                if ($newEnabled && !$agent->isAuthoritativeActive() && Schema::hasTable('ai_assistant_active_agents')) {
                    $existingActive = DB::table('ai_assistant_active_agents')
                        ->where('tenant_id', $tenantId)
                        ->where('capability_key', $newKey)
                        ->where('agent_id', '!=', $agent->id)
                        ->lockForUpdate()
                        ->first();

                    if ($existingActive) {
                        $existing = AIAssistantAgent::find($existingActive->agent_id);
                        $dept = AgentCapabilityRegistry::get($newKey)['department'] ?? $newKey;
                        $existingName = $existing ? $existing->name : 'another agent';
                        throw new InvalidArgumentException("Cannot enable: another agent ({$existingName}) is already active for [{$dept}].");
                    }
                }
                $agent->is_enabled = $newEnabled;
            }

            if (isset($data['sort_order'])) {
                $agent->sort_order = max(0, min(1000, (int) $data['sort_order']));
            }

            $agent->save();

            // Synchronize active agents unique table
            if (Schema::hasTable('ai_assistant_active_agents')) {
                $tenantId = (string) ($agent->tenant_id ?? '');
                if ($newEnabled) {
                    // Remove any old capability assignment for this agent
                    DB::table('ai_assistant_active_agents')
                        ->where('agent_id', $agent->id)
                        ->where('capability_key', '!=', $newKey)
                        ->delete();

                    DB::table('ai_assistant_active_agents')->updateOrInsert(
                        ['tenant_id' => $tenantId, 'capability_key' => $newKey],
                        ['agent_id' => $agent->id, 'updated_at' => now(), 'created_at' => now()]
                    );
                } else {
                    DB::table('ai_assistant_active_agents')->where('agent_id', $agent->id)->delete();
                }
            }

            return $agent;
        });
    }

    /**
     * Toggle enabled status of an agent.
     */
    public function toggleStatus(AIAssistantAgent $agent): AIAssistantAgent
    {
        return $this->updateAgent($agent, ['is_enabled' => !$agent->is_enabled]);
    }

    /**
     * Delete an agent safely (soft delete).
     */
    public function deleteAgent(AIAssistantAgent $agent): bool
    {
        return DB::transaction(function () use ($agent) {
            if (Schema::hasTable('ai_assistant_active_agents')) {
                DB::table('ai_assistant_active_agents')->where('agent_id', $agent->id)->delete();
            }
            return (bool) $agent->delete();
        });
    }

    /**
     * Ensure default agents are present in database without overwriting any custom renames.
     * Default initialization ONLY runs on clean install when no agent records exist.
     */
    public function ensureDefaultAgents(): void
    {
        if (AIAssistantAgent::withTrashed()->exists()) {
            return;
        }

        $defaults = [
            'business' => ['name' => 'Salama', 'avatar' => 'dripicons-briefcase', 'sort' => 1],
            'sales' => ['name' => 'Jason', 'avatar' => 'dripicons-cart', 'sort' => 2],
            'supply' => ['name' => 'Abdul', 'avatar' => 'dripicons-box', 'sort' => 3],
            'finance' => ['name' => 'Nora', 'avatar' => 'dripicons-wallet', 'sort' => 4],
            'people' => ['name' => 'Maya', 'avatar' => 'dripicons-user-group', 'sort' => 5],
            'restaurant' => ['name' => 'Rami', 'avatar' => 'dripicons-store', 'sort' => 6],
        ];

        DB::transaction(function () use ($defaults) {
            foreach ($defaults as $key => $meta) {
                $cap = AgentCapabilityRegistry::get($key);
                if (!$cap) {
                    continue;
                }
                $agent = AIAssistantAgent::create([
                    'name' => $meta['name'],
                    'capability_key' => $key,
                    'description' => $cap['description'] ?? null,
                    'avatar' => $meta['avatar'],
                    'is_enabled' => true,
                    'sort_order' => $meta['sort'],
                ]);

                if (Schema::hasTable('ai_assistant_active_agents')) {
                    DB::table('ai_assistant_active_agents')->updateOrInsert(
                        ['tenant_id' => '', 'capability_key' => $key],
                        ['agent_id' => $agent->id, 'created_at' => now(), 'updated_at' => now()]
                    );
                }
            }
        });
    }

    /**
     * Reconcile legacy enabled agents deterministically into ai_assistant_active_agents.
     * Winner selection rule:
     * 1. Existing valid authoritative assignment in ai_assistant_active_agents is preserved.
     * 2. Otherwise lowest sort_order ascending.
     * 3. Then oldest id ascending.
     * All non-winning duplicate enabled rows for the capability are set to is_enabled = false.
     */
    public function reconcileActiveAgents(?string $tenantId = null): void
    {
        if (!Schema::hasTable('ai_assistant_agents') || !Schema::hasTable('ai_assistant_active_agents')) {
            return;
        }

        DB::transaction(function () use ($tenantId) {
            $baseQuery = AIAssistantAgent::where('is_enabled', true)->whereNull('deleted_at');
            if ($tenantId !== null) {
                if ($tenantId === '') {
                    $baseQuery->where(function ($q) {
                        $q->whereNull('tenant_id')->orWhere('tenant_id', '');
                    });
                } else {
                    $baseQuery->where('tenant_id', $tenantId);
                }
            }

            $capabilities = (clone $baseQuery)->distinct()->pluck('capability_key');

            foreach ($capabilities as $capKey) {
                $tenantKey = $tenantId ?? '';

                // 1. Existing authoritative assignment first if valid
                $existingActive = DB::table('ai_assistant_active_agents')
                    ->where('tenant_id', $tenantKey)
                    ->where('capability_key', $capKey)
                    ->first();

                $winnerId = null;
                if ($existingActive) {
                    $isValid = AIAssistantAgent::where('id', $existingActive->agent_id)
                        ->where('is_enabled', true)
                        ->whereNull('deleted_at')
                        ->exists();
                    if ($isValid) {
                        $winnerId = (int) $existingActive->agent_id;
                    }
                }

                // 2. Otherwise lowest sort_order, then oldest id
                if (!$winnerId) {
                    $candQuery = AIAssistantAgent::where('capability_key', $capKey)
                        ->where('is_enabled', true)
                        ->whereNull('deleted_at');

                    if ($tenantKey === '') {
                        $candQuery->where(function ($q) {
                            $q->whereNull('tenant_id')->orWhere('tenant_id', '');
                        });
                    } else {
                        $candQuery->where('tenant_id', $tenantKey);
                    }

                    $winner = $candQuery->orderBy('sort_order', 'asc')
                        ->orderBy('id', 'asc')
                        ->first();

                    if ($winner) {
                        $winnerId = (int) $winner->id;
                        DB::table('ai_assistant_active_agents')->updateOrInsert(
                            ['tenant_id' => $tenantKey, 'capability_key' => $capKey],
                            ['agent_id' => $winnerId, 'updated_at' => now(), 'created_at' => now()]
                        );
                    }
                }

                // 3. Mark all non-winning duplicates as is_enabled = false
                if ($winnerId) {
                    $dupQuery = AIAssistantAgent::where('capability_key', $capKey)
                        ->where('id', '!=', $winnerId)
                        ->where('is_enabled', true)
                        ->whereNull('deleted_at');

                    if ($tenantKey === '') {
                        $dupQuery->where(function ($q) {
                            $q->whereNull('tenant_id')->orWhere('tenant_id', '');
                        });
                    } else {
                        $dupQuery->where('tenant_id', $tenantKey);
                    }

                    $dupQuery->update(['is_enabled' => false]);
                }
            }
        });
    }
}

<?php

namespace Modules\AIAssistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\AIAssistant\Entities\AIAssistantAgent;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Modules\AIAssistant\Services\AgentCapabilityRegistry;
use Modules\AIAssistant\Services\AgentService;

class AgentController extends Controller
{
    public function __construct(
        private AgentService $agentService,
        private AgentCapabilityRegistry $capabilityRegistry
    ) {}

    /**
     * List agents accessible to the current authenticated user.
     * If user has management permission and passes ?all=1, returns all agents including disabled ones.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated.'], 401);
        }

        $canManage = $this->canManageAgents($user);
        $includeDisabled = $request->boolean('all') && $canManage;

        $context = AssistantAccessContext::fromUser($user);
        $agents = $this->agentService->getAgentsForUser($context, includeDisabled: $includeDisabled);
        $capabilities = $canManage
            ? $this->capabilityRegistry->availableForBusiness()
            : AgentCapabilityRegistry::availableForUser($context);

        return response()->json([
            'status' => 'success',
            'can_manage' => $canManage,
            'capabilities' => $capabilities,
            'data' => $agents->map(fn(AIAssistantAgent $agent) => [
                'id' => $agent->id,
                'name' => $agent->name,
                'capability_key' => $agent->capability_key,
                'department' => $agent->department,
                'description' => $agent->description,
                'avatar' => $agent->avatar,
                'initials' => $agent->initials,
                'is_enabled' => (bool) $agent->isAuthoritativeActive(),
                'sort_order' => $agent->sort_order,
                'created_at' => $agent->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Get available capability profiles for creating or reassigning agents.
     * Strictly filters out capabilities belonging to disabled/uninstalled business modules,
     * and for non-managing users filters to capabilities the user has permission to access.
     */
    public function capabilities(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated.'], 401);
        }

        $canManage = $this->canManageAgents($user);
        $context = AssistantAccessContext::fromUser($user);

        if ($canManage) {
            $available = AgentCapabilityRegistry::availableForBusiness();
        } else {
            $available = AgentCapabilityRegistry::availableForUser($context);
        }

        $assigned = AIAssistantAgent::where('is_enabled', true)
            ->pluck('name', 'capability_key')
            ->toArray();

        $data = [];
        foreach ($available as $key => $cap) {
            $data[] = [
                'key' => $key,
                'department' => $cap['department'],
                'description' => $cap['description'],
                'default_name' => $cap['default_name'],
                'default_avatar' => $cap['default_avatar'],
                'is_assigned' => isset($assigned[$key]),
                'assigned_agent_name' => $assigned[$key] ?? null,
            ];
        }

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    /**
     * Create a new agent profile.
     * Restricted to users with ai-assistant-agent-manage permission or role <= 2.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$this->canManageAgents($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized to manage AI agents.'], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'capability_key' => 'required|string|max:50',
            'description' => 'nullable|string|max:1000',
            'avatar' => 'nullable|string|max:100',
            'is_enabled' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:1000',
        ]);

        try {
            $agent = $this->agentService->createAgent($validated, $user);

            return response()->json([
                'status' => 'success',
                'message' => 'Agent created successfully.',
                'data' => [
                    'id' => $agent->id,
                    'name' => $agent->name,
                    'capability_key' => $agent->capability_key,
                    'department' => $agent->department,
                    'description' => $agent->description,
                    'avatar' => $agent->avatar,
                    'initials' => $agent->initials,
                    'is_enabled' => (bool) $agent->is_enabled,
                    'sort_order' => $agent->sort_order,
                ],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'errors' => [
                    'capability_key' => [$e->getMessage()],
                ],
            ], 422);
        }
    }

    /**
     * Show a single agent profile.
     * Accessible to managers for all agents, or ordinary users if enabled and user has access.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated.'], 401);
        }

        $agent = $this->agentService->getAgent($id);
        if (!$agent) {
            return response()->json(['status' => 'error', 'message' => 'Agent not found.'], 404);
        }

        $canManage = $this->canManageAgents($user);
        if (!$canManage) {
            $context = AssistantAccessContext::fromUser($user);
            if (! $agent->isAuthoritativeActive()
                || ! AgentCapabilityRegistry::isAvailableForBusiness($agent->capability_key)
                || ! AgentCapabilityRegistry::isAccessibleForUser($agent->capability_key, $context)
            ) {
                return response()->json(['status' => 'error', 'message' => 'Agent not found.'], 404);
            }
        } elseif (!$agent->isAuthoritativeActive() && !$request->boolean('include_disabled') && !$request->boolean('all')) {
            return response()->json(['status' => 'error', 'message' => 'Agent not found.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $agent->id,
                'name' => $agent->name,
                'capability_key' => $agent->capability_key,
                'department' => $agent->department,
                'description' => $agent->description,
                'avatar' => $agent->avatar,
                'initials' => $agent->initials,
                'is_enabled' => (bool) $agent->isAuthoritativeActive(),
                'sort_order' => $agent->sort_order,
            ],
        ]);
    }

    /**
     * Update an agent profile.
     * Restricted to users with ai-assistant-agent-manage permission or role <= 2.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$this->canManageAgents($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized to manage AI agents.'], 403);
        }

        $agent = $this->agentService->getAgent($id);
        if (!$agent) {
            return response()->json(['status' => 'error', 'message' => 'Agent not found.'], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'capability_key' => 'sometimes|required|string|max:50',
            'description' => 'nullable|string|max:1000',
            'avatar' => 'nullable|string|max:100',
            'is_enabled' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:1000',
        ]);

        try {
            $agent = $this->agentService->updateAgent($agent, $validated);

            return response()->json([
                'status' => 'success',
                'message' => 'Agent updated successfully.',
                'data' => [
                    'id' => $agent->id,
                    'name' => $agent->name,
                    'capability_key' => $agent->capability_key,
                    'department' => $agent->department,
                    'description' => $agent->description,
                    'avatar' => $agent->avatar,
                    'initials' => $agent->initials,
                    'is_enabled' => (bool) $agent->is_enabled,
                    'sort_order' => $agent->sort_order,
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Toggle active/disabled status for an agent.
     */
    public function toggleStatus(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$this->canManageAgents($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized to manage AI agents.'], 403);
        }

        $agent = $this->agentService->getAgent($id);
        if (!$agent) {
            return response()->json(['status' => 'error', 'message' => 'Agent not found.'], 404);
        }

        try {
            $agent = $this->agentService->toggleStatus($agent);

            return response()->json([
                'status' => 'success',
                'message' => 'Agent status updated successfully.',
                'data' => [
                    'id' => $agent->id,
                    'is_enabled' => (bool) $agent->is_enabled,
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Soft delete an agent profile.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$this->canManageAgents($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized to manage AI agents.'], 403);
        }

        $agent = $this->agentService->getAgent($id);
        if (!$agent) {
            return response()->json(['status' => 'error', 'message' => 'Agent not found.'], 404);
        }

        $this->agentService->deleteAgent($agent);

        return response()->json([
            'success' => true,
            'status' => 'success',
            'message' => 'Agent deleted successfully.',
        ]);
    }

    /**
     * Helper to verify agent management authority.
     */
    private function canManageAgents(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ((int) ($user->role_id ?? 0) <= 2) {
            return true;
        }

        return $user->can('ai-assistant-agent-manage');
    }
}

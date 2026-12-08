<?php

namespace Modules\AIAssistant\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Modules\AIAssistant\Services\AgentCapabilityRegistry;
use Modules\AIAssistant\Services\AgentService;
use Modules\AIAssistant\Services\StructuredQuestionEngine;
use Modules\AIAssistant\Specialists\SpecialistRegistry;

class AIAssistantController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $theme = env('THEME', 'default');
        if (\Schema::hasTable('general_settings')) {
            $theme = \App\Models\GeneralSetting::latest()->value('theme');
        }

        $questionEngine = app(StructuredQuestionEngine::class);
        $specialistRegistry = app(SpecialistRegistry::class);
        $agentService = app(AgentService::class);
        $capabilityRegistry = app(AgentCapabilityRegistry::class);

        $user = $request->user();
        $context = $user ? AssistantAccessContext::fromUser($user) : null;
        $specialists = $specialistRegistry ? $specialistRegistry->all() : [];
        $initialSuggestions = $context ? $questionEngine->getSuggestionsForPage($context, 'dashboard', 8) : [];
        $initialGrouped = $context ? $questionEngine->getAvailableGrouped($context) : [];

        $canManageAgents = $this->canManageAgents($user);
        $canManageProviders = $this->canManageProviders($user);
        $agents = $context ? $agentService->getAgentsForUser($context, includeDisabled: $canManageAgents) : collect();
        $availableCapabilities = $context ? $capabilityRegistry->availableForUser($context) : [];
        $businessCapabilities = $canManageAgents ? $capabilityRegistry->availableForBusiness() : $availableCapabilities;

        return view('aiassistant::index', compact(
            'theme',
            'specialists',
            'initialSuggestions',
            'initialGrouped',
            'agents',
            'availableCapabilities',
            'businessCapabilities',
            'canManageAgents',
            'canManageProviders'
        ));
    }

    protected function canManageProviders($user): bool
    {
        if (!$user) {
            return false;
        }

        $roleId = (int) ($user->role_id ?? 0);
        if ($roleId === 1 || $roleId === 2) {
            return true;
        }

        if (method_exists($user, 'hasPermissionTo')) {
            try {
                return $user->hasPermissionTo('ai-assistant-provider-manage');
            } catch (\Throwable $e) {
                // fall through
            }
        }

        if (method_exists($user, 'can')) {
            try {
                return $user->can('ai-assistant-provider-manage');
            } catch (\Throwable $e) {
                // fall through
            }
        }

        return false;
    }

    protected function canManageAgents($user): bool
    {
        if (!$user) {
            return false;
        }

        $roleId = (int) ($user->role_id ?? 0);
        if ($roleId === 1 || $roleId === 2) {
            return true;
        }

        if (method_exists($user, 'hasPermissionTo')) {
            try {
                return $user->hasPermissionTo('ai-assistant-agent-manage');
            } catch (\Throwable $e) {
                // fall through
            }
        }

        if (method_exists($user, 'can')) {
            try {
                return $user->can('ai-assistant-agent-manage');
            } catch (\Throwable $e) {
                // fall through
            }
        }

        return false;
    }
}

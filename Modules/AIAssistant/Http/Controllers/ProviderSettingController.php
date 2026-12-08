<?php

namespace Modules\AIAssistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Modules\AIAssistant\Entities\AIProviderSetting;
use Modules\AIAssistant\Services\AIProviderRegistry;

class ProviderSettingController extends Controller
{
    public function __construct(private AIProviderRegistry $registry) {}

    public function index(Request $request): JsonResponse
    {
        if (!$this->canManageProviders($request->user())) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized to manage AI providers.'], 403);
        }

        if (!Schema::hasTable('ai_provider_settings')) {
            return response()->json([
                'status' => 'error',
                'message' => 'AI provider settings migration has not been applied.',
            ], 503);
        }

        $tenantId = $this->tenantId();
        $query = AIProviderSetting::query();
        $tenantId === null ? $query->whereNull('tenant_id') : $query->where('tenant_id', $tenantId);

        $settings = $query->orderBy('provider')->get()->map(fn (AIProviderSetting $setting) => [
            'provider' => $setting->provider,
            'model' => $setting->model,
            'is_enabled' => (bool) $setting->is_enabled,
            'has_api_key' => !empty($setting->api_key),
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ]);

        return response()->json([
            'status' => 'success',
            'supported_providers' => $this->registry->keys(),
            'data' => $settings,
        ]);
    }

    public function update(Request $request, string $provider): JsonResponse
    {
        if (!$this->canManageProviders($request->user())) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized to manage AI providers.'], 403);
        }

        if (!$this->registry->has($provider)) {
            return response()->json(['status' => 'error', 'message' => 'Unsupported AI provider.'], 422);
        }

        if (!Schema::hasTable('ai_provider_settings')) {
            return response()->json([
                'status' => 'error',
                'message' => 'AI provider settings migration has not been applied.',
            ], 503);
        }

        $validated = $request->validate([
            'api_key' => 'nullable|string|max:4096',
            'model' => 'required|string|max:191',
            'is_enabled' => 'required|boolean',
        ]);

        $tenantId = $this->tenantId();
        $setting = AIProviderSetting::query()
            ->where('provider', $provider)
            ->when($tenantId === null, fn ($q) => $q->whereNull('tenant_id'))
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->first();

        $attributes = [
            'tenant_id' => $tenantId,
            'provider' => $provider,
            'base_url' => config("aiassistant.providers.{$provider}.base_url"),
            'model' => $validated['model'],
            'is_enabled' => (bool) $validated['is_enabled'],
            'settings' => $setting?->settings ?? [],
        ];

        if (array_key_exists('api_key', $validated) && filled($validated['api_key'])) {
            $attributes['api_key'] = trim($validated['api_key']);
        } elseif (!$setting) {
            $attributes['api_key'] = null;
        }

        if ((bool) $validated['is_enabled'] && empty($attributes['api_key'] ?? $setting?->api_key)) {
            return response()->json([
                'status' => 'error',
                'message' => 'An API key is required before enabling this provider.',
                'errors' => ['api_key' => ['An API key is required before enabling this provider.']],
            ], 422);
        }

        // Keep exactly one provider enabled per tenant scope for deterministic resolution.
        if ((bool) $validated['is_enabled']) {
            AIProviderSetting::query()
                ->when($tenantId === null, fn ($q) => $q->whereNull('tenant_id'))
                ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
                ->where('provider', '!=', $provider)
                ->update(['is_enabled' => false]);
        }

        if ($setting) {
            $setting->fill($attributes)->save();
        } else {
            $setting = AIProviderSetting::create($attributes);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'AI provider settings updated.',
            'data' => [
                'provider' => $setting->provider,
                'model' => $setting->model,
                'is_enabled' => (bool) $setting->is_enabled,
                'has_api_key' => !empty($setting->api_key),
            ],
        ]);
    }

    public function disable(Request $request, string $provider): JsonResponse
    {
        if (!$this->canManageProviders($request->user())) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized to manage AI providers.'], 403);
        }

        if (!$this->registry->has($provider)) {
            return response()->json(['status' => 'error', 'message' => 'Unsupported AI provider.'], 422);
        }

        $tenantId = $this->tenantId();
        AIProviderSetting::query()
            ->where('provider', $provider)
            ->when($tenantId === null, fn ($q) => $q->whereNull('tenant_id'))
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->update(['is_enabled' => false]);

        return response()->json(['status' => 'success']);
    }

    private function tenantId(): ?string
    {
        return function_exists('tenant') && tenant('id') ? (string) tenant('id') : null;
    }

    private function canManageProviders(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ((int) ($user->role_id ?? 0) <= 2) {
            return true;
        }

        return $user->can('ai-assistant-provider-manage');
    }
}

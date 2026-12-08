<?php

namespace Modules\AIAssistant\Services;

use Illuminate\Support\Facades\Schema;
use Modules\AIAssistant\Entities\AIProviderSetting;
use Throwable;

class AIProviderSettingResolver
{
    public function enabledForCurrentTenant(): ?AIProviderSetting
    {
        try {
            if (!Schema::hasTable('ai_provider_settings')) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }

        $tenantId = function_exists('tenant') && tenant('id') ? (string) tenant('id') : null;

        $query = AIProviderSetting::query()->where('is_enabled', true);
        $tenantId === null
            ? $query->whereNull('tenant_id')
            : $query->where('tenant_id', $tenantId);

        return $query->orderBy('id')->first();
    }
}

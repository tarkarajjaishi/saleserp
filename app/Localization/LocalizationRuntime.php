<?php

namespace App\Localization;

/** Select the translation system from trusted database/tenancy state. */
class LocalizationRuntime
{
    public static function isLandlord(): bool
    {
        return (bool) config('database.connections.saleprosaas_landlord')
            && config('database.default') === 'saleprosaas_landlord';
    }

    public static function reset(): void
    {
        app()->forgetInstance(LocalizationStore::class);
        app()->forgetInstance(LocalizationContext::class);
        if (app()->resolved('translator')) app('translator')->setLoaded([]);
    }

    public static function landlordLocale(\Illuminate\Http\Request $request): string
    {
        $connection = \Illuminate\Support\Facades\DB::connection('saleprosaas_landlord');
        if (!$connection->getDatabaseName() || !$connection->getSchemaBuilder()->hasTable('languages')) return 'en';
        $languages = $connection->table('languages')->get(['code', 'is_default']);
        // Superadmin uses its configured default; the public site has its own cookie.
        if (!$request->is('superadmin*')) {
            $cookie = $request->cookie('frontend_language');
            if (is_string($cookie) && $languages->contains('code', $cookie)) return $cookie;
        }
        return $languages->firstWhere('is_default', true)?->code ?? 'en';
    }
}

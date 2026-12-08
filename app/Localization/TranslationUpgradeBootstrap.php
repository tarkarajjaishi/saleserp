<?php

namespace App\Localization;

/** Activate release dependencies for the old request that extracted the ZIP. */
class TranslationUpgradeBootstrap
{
    public static function prepare(): void
    {
        config(['localization' => require config_path('localization.php')]);
        // The old LanguageServiceProvider class may already be loaded in memory.
        // Bind directly rather than trying to reload that class after extraction.
        app()->scoped(LocalizationContext::class, fn () => new LocalizationContext(
            config('localization.scope'), config('localization.product'),
            config('localization.connection') ?? config('database.default')
        ));
        app()->scoped(LocalizationStore::class);
        app()->singleton(PackCatalog::class);
        app()->forgetInstance(PackCatalog::class);
        LocalizationRuntime::reset();
        if (config('database.connections.saleprosaas_landlord') && !app()->bound('localization.upgrade_bootstrapped')) {
            foreach (['BootstrappingTenancy', 'TenancyBootstrapped', 'RevertingToCentralContext', 'RevertedToCentralContext'] as $event) {
                app('events')->listen('Stancl\\Tenancy\\Events\\'.$event, fn () => LocalizationRuntime::reset());
            }
            app()->instance('localization.upgrade_bootstrapped', true);
        }
    }
}

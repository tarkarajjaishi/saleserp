<?php

namespace App\Providers;

use App\Localization\LocalizationContext;
use App\Localization\LocalizationStore;
use App\Localization\PackCatalog;
use Illuminate\Support\ServiceProvider;

class LanguageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(LocalizationContext::class, fn () => new LocalizationContext(
            config('localization.scope'), config('localization.product'),
            config('localization.connection') ?? (config('database.connections.saleprosaas_landlord') ? config('database.default') : null)
        ));
        $this->app->scoped(LocalizationStore::class);
        $this->app->singleton(PackCatalog::class);
    }

    public function boot(): void
    {
        $reset = function () {
            $this->app->forgetInstance(LocalizationStore::class);
            $this->app->forgetInstance(LocalizationContext::class);
            if ($this->app->resolved('translator')) $this->app['translator']->setLoaded([]);
            $this->app->setLocale('en');
            config(['localization.direction' => 'ltr']);
        };
        foreach ([\Illuminate\Queue\Events\JobProcessing::class, \Illuminate\Queue\Events\JobProcessed::class,
            \Illuminate\Queue\Events\JobExceptionOccurred::class] as $event) $this->app['events']->listen($event, $reset);

        if (config('database.connections.saleprosaas_landlord')) {
            $frames = [];
            $this->app['events']->listen('Stancl\\Tenancy\\Events\\BootstrappingTenancy', function () use (&$frames, $reset) {
                $frames[] = [$this->app->getLocale(), config('localization.direction', 'ltr')];
                $reset();
            });
            // A bootstrapper may resolve translations before the DB switch completes.
            $this->app['events']->listen('Stancl\\Tenancy\\Events\\TenancyBootstrapped', fn () => \App\Localization\LocalizationRuntime::reset());
            $this->app['events']->listen('Stancl\\Tenancy\\Events\\RevertingToCentralContext', $reset);
            $this->app['events']->listen('Stancl\\Tenancy\\Events\\RevertedToCentralContext', function () use (&$frames) {
                \App\Localization\LocalizationRuntime::reset();
                [$locale, $direction] = array_pop($frames) ?? ['en', 'ltr'];
                $this->app->setLocale($locale);
                config(['localization.direction' => $direction]);
            });
        }
    }
}

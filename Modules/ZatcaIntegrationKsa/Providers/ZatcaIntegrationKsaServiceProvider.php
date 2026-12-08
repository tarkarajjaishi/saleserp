<?php

namespace Modules\ZatcaIntegrationKsa\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\ZatcaIntegrationKsa\Contracts\ZatcaEngine;
use Modules\ZatcaIntegrationKsa\Services\CorecaveZatcaEngine;
use Modules\ZatcaIntegrationKsa\Services\ZatcaModeService;
use Modules\ZatcaIntegrationKsa\Services\ZatcaQrResolver;
use Modules\ZatcaIntegrationKsa\Services\ZatcaDocumentService;
use Modules\ZatcaIntegrationKsa\Services\ZatcaSaleSnapshotFactory;
use Modules\ZatcaIntegrationKsa\Services\ZatcaEgsLifecycleService;
use Illuminate\Console\Scheduling\Schedule;
use Modules\ZatcaIntegrationKsa\Console\RetryZatcaDocuments;

class ZatcaIntegrationKsaServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'ZatcaIntegrationKsa';

    protected string $moduleNameLower = 'zatcaintegrationksa';

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
        $this->loadViewsFrom(module_path($this->moduleName, 'Resources/views'), $this->moduleNameLower);
        $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);

        if ($this->app->runningInConsole()) {
            $this->commands([RetryZatcaDocuments::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $command = config('database.connections.saleprosaas_landlord')
                ? 'tenants:run zatca:retry-pending'
                : 'zatca:retry-pending';

            $schedule->command($command)
                ->everyMinute()
                ->withoutOverlapping(10);
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'),
            $this->moduleNameLower
        );

        $this->app->bind(ZatcaEngine::class, CorecaveZatcaEngine::class);
        $this->app->singleton(ZatcaModeService::class);
        $this->app->singleton(ZatcaQrResolver::class);
        $this->app->singleton(ZatcaSaleSnapshotFactory::class);
        $this->app->singleton(ZatcaDocumentService::class);
        $this->app->singleton(ZatcaEgsLifecycleService::class);
    }
}

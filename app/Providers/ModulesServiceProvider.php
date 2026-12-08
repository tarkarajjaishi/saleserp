<?php

namespace App\Providers;

use Nwidart\Modules\LaravelModulesServiceProvider;

/**
 * laravel-modules 13 registers module providers while the package registers,
 * so module routes load before SalePro's own. The eCommerce storefront's
 * "{slug}" and "products/{collection}" routes would then answer core admin
 * URLs such as /couriers. Register the modules on boot instead, the order
 * laravel-modules 10 used, so module routes load after the core routes.
 */
class ModulesServiceProvider extends LaravelModulesServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(base_path('vendor/nwidart/laravel-modules/config/config.php'), 'modules');

        $this->registerServices();
        $this->setupStubPath();
        $this->registerProviders();

        $this->registerMigrations();
        $this->registerTranslations();
        $this->registerEventDiscovery();
        $this->registerActuatorEndpoint();
    }

    public function boot()
    {
        parent::boot();

        $this->registerModules();
    }
}

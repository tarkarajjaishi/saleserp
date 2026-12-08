<?php

namespace Modules\ZatcaIntegrationKsa\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        parent::boot();
    }

    public function map(): void
    {
        Route::middleware('web')
            ->group(module_path('ZatcaIntegrationKsa', 'Routes/web.php'));
    }
}

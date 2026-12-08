<?php

namespace Modules\Cheque\Providers;

use Illuminate\Support\ServiceProvider;

class ChequeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'cheque');
        $this->loadRoutesFrom(__DIR__ . '/../Routes/web.php');
    }
}

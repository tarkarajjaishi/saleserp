<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use App\Models\Translation;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\App;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Auth;
use App\Models\GeneralSetting;
use App\Services\PermissionService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Path relative to the root of your project
        $helperFile = app_path('Helpers/helpers.php');

        if (file_exists($helperFile)) {
            require_once($helperFile);
        }

        $this->app->extend('translator', function ($service, $app) {
            $trans = new \App\Services\SaleProTranslator($service->getLoader(), $service->getLocale());
            $trans->setFallback($service->getFallback());
            return $trans;
        });
    }


    public function boot()
    {
        if (class_exists('App\Models\Sale')) {
            \Illuminate\Database\Eloquent\Relations\Relation::morphMap([
                'sale' => \App\Models\Sale::class,
            ]);
        }
        Schema::defaultStringLength(191);

        Blade::if('module', function (string $module) {
            return app(\App\Services\ModuleAccessService::class)->userCanAccess(Auth::user(), $module);
        });
        Blade::if('moduleEnabled', function (string $module) {
            return app(\App\Services\ModuleAccessService::class)->businessEnabled($module);
        });
        Blade::if('moduleCan', function (string $module, string $permission) {
            return app(\App\Services\ModuleAccessService::class)->can(Auth::user(), $module, $permission);
        });
        $this->app->bind(\App\ViewModels\ISmsModel::class, \App\ViewModels\SmsModel::class);

        $viewComposerLogic = function () {
            View::composer('*', function ($view) {
                if (!isset($view->getData()['errors'])) {
                    try {
                        $view->with('errors', session()->get('errors', new \Illuminate\Support\ViewErrorBag()));
                    } catch (\Throwable $e) {
                        $view->with('errors', new \Illuminate\Support\ViewErrorBag());
                    }
                }
            });

            View::composer(
                ['backend.layout.0main_rtl', 'backend.layout.main', 'backend.sale.pos'],
                function ($view) {
                    $general_setting = gen_setting();

                    $alert_product = Cache::remember('alert_product_count', 60 * 15, function () {
                        try {
                            if (!Schema::hasTable('products')) {
                                return 0;
                            }
                            return DB::table('products')
                                ->where('is_active', true)
                                ->whereColumn('alert_quantity', '>', 'qty')
                                ->count();
                        } catch (\Throwable $e) {
                            return 0;
                        }
                    });

                    $dso_alert_product_no = Cache::remember(
                        'dso_alert_count_' . date('Y-m-d'),
                        60 * 15,
                        function () {
                            try {
                                if (!Schema::hasTable('dso_alerts')) {
                                    return 0;
                                }
                                $record = DB::table('dso_alerts')
                                    ->select('number_of_products')
                                    ->whereDate('created_at', date('Y-m-d'))
                                    ->first();

                                return $record?->number_of_products ?? 0;
                            } catch (\Throwable $e) {
                                return 0;
                            }
                        }
                    );

                    $days = (int) ($general_setting->expiry_alert_days ?? 0);

                    $expire_alert_products = Cache::remember(
                        'expire_alert_count_' . $days,
                        60 * 15,
                        function () use ($days) {
                            try {
                                if (!Schema::hasTable('product_batches') || !Schema::hasTable('products')) {
                                    return 0;
                                }
                                return DB::table('product_batches')
                                    ->join('products', 'products.id', '=', 'product_batches.product_id')
                                    ->where('products.is_active', true)
                                    ->where('product_batches.qty', '>', 0)
                                    ->whereDate(
                                        'product_batches.expired_date',
                                        '<=',
                                        now()->addDays($days)->format('Y-m-d')
                                    )
                                    ->count();
                            } catch (\Throwable $e) {
                                return 0;
                            }
                        }
                    );

                    $pending_ecommerce_orders = 0;
                    try {
                        if (Schema::hasTable('sales') && Schema::hasColumn('sales', 'sale_type') && Schema::hasColumn('sales', 'sale_status')) {
                            $pending_ecommerce_orders = DB::table('sales')
                                ->where('sale_type', 'online')
                                ->where('sale_status', 2)
                                ->count();
                        }
                    } catch (\Throwable $e) {
                        $pending_ecommerce_orders = 0;
                    }

                    $user = Auth::user();
                    $role_has_permissions_list = collect();
                    if ($user?->role_id) {
                        try {
                            if (Schema::hasTable('permissions') && Schema::hasTable('role_has_permissions')) {
                                $roleId = $user->role_id;
                                $role_has_permissions_list = DB::table('permissions')
                                    ->join('role_has_permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                                    ->where('role_has_permissions.role_id', $roleId)
                                    ->where(fn ($query) => $query->where('permissions.guard_name', 'web')->orWhereNull('permissions.guard_name'))
                                    ->select('permissions.name')
                                    ->get();
                            }
                        } catch (\Throwable $e) {
                            $role_has_permissions_list = collect();
                        }
                    }

                    $languages = app(\App\Localization\LocalizationStore::class)->languages()->filter(fn ($language) => $language->enabled);

                    $view->with([
                        'alert_product' => $view->getData()['alert_product'] ?? $alert_product,
                        'dso_alert_product_no' => $view->getData()['dso_alert_product_no'] ?? $dso_alert_product_no,
                        'expire_alert_products' => $view->getData()['expire_alert_products'] ?? $expire_alert_products,
                        'pending_ecommerce_orders' => $view->getData()['pending_ecommerce_orders'] ?? $pending_ecommerce_orders,
                        'role_has_permissions_list' => $view->getData()['role_has_permissions_list'] ?? $role_has_permissions_list,
                        'languages' => $view->getData()['languages'] ?? $languages,
                        'errors' => $view->getData()['errors'] ?? session()->get('errors', new \Illuminate\Support\ViewErrorBag()),
                        'theme' => $view->getData()['theme'] ?? session()->get('theme', 'default.css'),
                        'theme_font' => $view->getData()['theme_font'] ?? session()->get('theme_font', 'inter'),
                        'theme_color' => $view->getData()['theme_color'] ?? session()->get('theme_color', '#5643d2'),
                        'product_qty_alert_active' => $view->getData()['product_qty_alert_active'] ?? false,
                    ]);
                }
            );
        };

        // HTTP/queue language resolution and the DB loader own translation state.
        $translationLogic = static function () {};

        $maintenanceCheck = function () {
            if ($this->app->runningInConsole()) {
                return;
            }

            if (!Schema::hasTable('general_settings')) {
                return;
            }

            $general_setting = GeneralSetting::latest()->first();

            if (!$general_setting || empty($general_setting->maintenance_allowed_ips)) {
                return;
            }

            $allowedIps = array_map(
                'trim',
                explode(',', $general_setting->maintenance_allowed_ips)
            );

            if (!in_array(request()->ip(), $allowedIps)) {
                abort(503);
            }
        };

        if (config('database.connections.saleprosaas_landlord')) {
            // No cookie/file translation overlay: the trusted localization adapter owns loading.

            Event::listen(TenancyBootstrapped::class, function () use ($translationLogic, $maintenanceCheck, $viewComposerLogic) {
                $translationLogic();
                $maintenanceCheck();
                $viewComposerLogic();
            });
        } else {
            if (empty(config('database.connections.mysql.database'))) {
                if (!$this->app->runningInConsole() && !request()->is('install/*')) {
                    redirect('/install/step-1')->send();
                }
                return;
            }
            $translationLogic();
            $maintenanceCheck();
            $viewComposerLogic();
        }
    }
}

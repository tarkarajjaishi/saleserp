<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Auth;
use App\Models\Language;
use Illuminate\Support\Facades\Cache;

class Common
{
    use \App\Traits\TenantInfo;

    public function handle(Request $request, Closure $next)
    {

        //get general setting value
        $general_setting = gen_setting();

        // ✅ Timezone setup
        $timezone = $general_setting->timezone ?? config('app.timezone');
        config(['app.timezone' => $timezone]);
        date_default_timezone_set($timezone);

        $todayDate = date("Y-m-d");
        $subscriptionRenewalReminder = null;
        if(config('database.connections.saleprosaas_landlord')) {
            $subdomain = $this->getTenantId();
            
            $tenant = \App\Models\landlord\Tenant::find($subdomain);
            $tenantStatus = 1;
            if ($tenant) {
                $tenantStatus = isset($tenant->status) ? $tenant->status : 1;
            }

            if ($tenantStatus == 0) {
                auth()->logout();
                if (!request()->is('login')) {
                    return redirect('/login')->with('not_permitted', __('db.account_inactive'));
                }
            } elseif ($tenant?->subscription_type !== 'profit_commission' && $general_setting->expiry_date) {
                $expiry_date = date("Y-m-d", strtotime($general_setting->expiry_date));
                if($todayDate > $expiry_date) {
                    auth()->logout();
                    return redirect('https://'.env('CENTRAL_DOMAIN').'/contact-for-renewal?id='.$subdomain);
                }
                $daysRemaining = (int) \Carbon\Carbon::parse($todayDate)->diffInDays(
                    \Carbon\Carbon::parse($expiry_date), false
                );
                if ($daysRemaining >= 0 && $daysRemaining <= 7) {
                    $subscriptionRenewalReminder = [
                        'days' => $daysRemaining,
                        'url' => 'https://'.env('CENTRAL_DOMAIN').'/contact-for-renewal?id='.rawurlencode($subdomain),
                    ];
                }
            }
            View::share('subdomain', $subdomain);
        }
        View::share('subscriptionRenewalReminder', $subscriptionRenewalReminder);
        // Installed/enabled languages are resolved per trusted context.
        View::share('languages', app(\App\Localization\LocalizationStore::class)->languages()->filter(fn ($language) => $language->enabled));

        //setting theme customizer properties
        View::share('theme', $_COOKIE['theme'] ?? 'light');
        View::share('theme_color', $_COOKIE['theme_color'] ?? '#5643d2');
        View::share('theme_font', $_COOKIE['theme_font'] ?? 'inter');

        // Currency data is small and is configuration-sensitive. Read the current rows so
        // edited/deactivated currencies can never remain visible from a year-long stale cache.
        $currency_list = \App\Models\Currency::where('is_active', true)->get();
        $currency = $currency_list->find($general_setting->currency) ?? $currency_list->first();

        // Keep legacy controller cache lookups in sync with the database, but only
        // write when the rows changed: two cache writes on every request were
        // costly on Windows file caches and contended under parallel requests.
        $currencyFingerprint = md5($currency_list->toJson().'|'.($currency?->id ?? ''));
        if (Cache::get('currency_cache_fingerprint') !== $currencyFingerprint
            || !Cache::has('currency_list') || !Cache::has('currency')) {
            Cache::put('currency_list', $currency_list, 60 * 60 * 24);
            Cache::put('currency', $currency, 60 * 60 * 24);
            Cache::put('currency_cache_fingerprint', $currencyFingerprint, 60 * 60 * 24);
        }

        View::share('general_setting', $general_setting);
        View::share('currency', $currency);
        View::share('currency_list', $currency_list);
        config([
            'staff_access' => $general_setting->staff_access,
            'is_packing_slip' => $general_setting->is_packing_slip,
            'date_format' => $general_setting->date_format,
            'currency' => $currency->symbol ?? $currency->code ?? '',
            'currency_position' => $general_setting->currency_position ?? 'prefix',
            'decimal' => $general_setting->decimal ?? 2,
            'is_zatca' => $general_setting->is_zatca,
            'zatca_mode' => $general_setting->zatca_mode ?? ($general_setting->is_zatca ? 'phase1' : 'disabled'),
            'company_name' => $general_setting->company_name,
            'vat_registration_number' => $general_setting->vat_registration_number,
            'without_stock' => $general_setting->without_stock,
            'addons' => $general_setting->modules,
        ]);

        // Alert queries and view share moved to AppServiceProvider View Composer

        if (Auth::check()) {
            $roleId = Auth::user()->role_id;
            $key = 'common.role.'.config('database.default').'.'.DB::connection()->getDatabaseName().'.'.$roleId;
            $roleData = $request->attributes->get($key);
            if ($roleData === null) {
                $roleData = [
                    'role' => DB::table('roles')->find($roleId),
                    'permission_list' => DB::table('permissions')->get(),
                    'role_has_permissions' => DB::table('role_has_permissions')->where('role_id', $roleId)->get(),
                    'role_has_permissions_list' => DB::table('permissions')
                    ->join('role_has_permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                    ->where('role_id', $roleId)
                    ->select('permissions.name')
                    ->get(),
                ];
                $request->attributes->set($key, $roleData);
            }
            foreach ($roleData as $name => $value) View::share($name, $value);
        }

        // categories_list moved to helpers.php as get_active_categories()

        if (config('database.connections.saleprosaas_landlord')) {
            return app(EnsureCommissionSubscriptionAccess::class)->handle($request, $next);
        }

        return $next($request);
    }
}

<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\GeneralSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One place that decides and changes the business's default currency.
 *
 * The default currency is general_settings.currency and always has an
 * exchange rate of 1. Every other rate is "units of that currency per one
 * unit of the default", so changing the default divides the other rates by
 * the new default's old rate. Stored sale and purchase amounts are not
 * converted.
 */
class DefaultCurrencyService
{
    public function defaultId(): ?int
    {
        $id = GeneralSetting::latest()->value('currency');

        return $id ? (int) $id : null;
    }

    /** True when there is no active default currency to compare against. */
    public function missingDefault(): bool
    {
        $id = $this->defaultId();

        return !$id || !Currency::where('id', $id)->where('is_active', true)->exists();
    }

    public function setDefault(Currency $currency): void
    {
        if (!$currency->is_active) {
            throw ValidationException::withMessages(['currency' => __('db.currency_default_inactive')]);
        }
        $this->assertBillingCurrency($currency->code);

        DB::transaction(function () use ($currency) {
            $currency = Currency::whereKey($currency->id)->lockForUpdate()->firstOrFail();
            $base = (float) $currency->exchange_rate;
            if ($base <= 0) {
                throw ValidationException::withMessages(['exchange_rate' => __('db.currency_default_invalid_rate')]);
            }
            if (abs($base - 1.0) > 1e-12) {
                Currency::whereKeyNot($currency->id)->lockForUpdate()->get()->each(function (Currency $other) use ($base) {
                    $other->update(['exchange_rate' => round((float) $other->exchange_rate / $base, 10)]);
                });
            }
            $currency->update(['exchange_rate' => 1]);
            GeneralSetting::latest()->firstOrFail()->update(['currency' => $currency->id]);
        });

        cache()->forget('general_setting');
        cache()->forget('currency');
        cache()->forget('currency_list');
    }

    /** SaaS tenants billed on profit commission must keep the agreed billing currency. */
    public function assertBillingCurrency(?string $code): void
    {
        if (!config('database.connections.saleprosaas_landlord')
            || !function_exists('tenant') || tenant('subscription_type') !== 'profit_commission') {
            return;
        }
        $profile = \App\Models\landlord\TenantBillingProfile::where('tenant_id', tenant('id'))->firstOrFail();
        if ($code !== $profile->currency) {
            throw ValidationException::withMessages([
                'currency' => 'This subscription requires the agreed billing currency: '.$profile->currency,
            ]);
        }
    }
}

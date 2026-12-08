<?php

namespace App\Services;

use App\Models\GeneralSetting;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RecurringBusinessClock
{
    public function timezone(): string
    {
        if (config('database.connections.saleprosaas_landlord')
            && ((!function_exists('tenant') || !tenant()) || DB::getDefaultConnection() !== 'tenant')) {
            throw new RuntimeException('Recurring billing requires an initialized tenant database.');
        }
        $zone = GeneralSetting::latest('id')->value('timezone') ?: config('app.timezone', 'UTC');
        try {
            new DateTimeZone($zone);
        } catch (\Throwable $e) {
            throw new RuntimeException('Configure a valid business timezone before recurring billing.', 0, $e);
        }
        return $zone;
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfDay();
    }
}

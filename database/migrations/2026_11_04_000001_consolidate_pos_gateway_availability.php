<?php

use App\Services\Payment\PosGatewayCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('external_services') || !Schema::hasTable('pos_setting')) {
            return;
        }

        $setting = DB::table('pos_setting')->orderByDesc('id')->first(['payment_options']);
        if (!$setting) {
            return;
        }

        $selectedMethods = array_map('trim', explode(',', (string) $setting->payment_options));
        $methodsByName = array_flip(PosGatewayCatalog::GATEWAYS);

        foreach (DB::table('external_services')->where('type', 'payment')->get(['id', 'name', 'module_status']) as $gateway) {
            $method = $methodsByName[$gateway->name] ?? null;
            if ($method === null) {
                continue;
            }

            $modules = json_decode((string) $gateway->module_status, true);
            $modules = is_array($modules) ? $modules : [];
            $wasAvailable = ($modules['pos'] ?? false) === true;
            $available = $wasAvailable && in_array($method, $selectedMethods, true);
            if ($wasAvailable !== $available) {
                $modules['pos'] = $available;
                DB::table('external_services')->where('id', $gateway->id)
                    ->update(['module_status' => json_encode($modules)]);
            }
        }
    }

    public function down(): void
    {
        // The previous POS choices cannot be recovered after users change them.
    }
};

<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class TenantBrandingPermissions
{
    public function get(): array
    {
        $permissions = ['site_title' => true, 'developed_by' => true];

        // Standalone installations must never depend on a landlord database.
        if (!config('database.connections.saleprosaas_landlord') || !tenant()) {
            return $permissions;
        }

        // Read centrally on every request so switch changes take effect immediately.
        $settings = DB::connection('saleprosaas_landlord')->table('general_settings')->latest('id')->first();
        foreach ($permissions as $field => $allowed) {
            $permissions[$field] = (bool) ($settings->{'allow_tenant_change_'.$field} ?? false);
        }

        return $permissions;
    }
}

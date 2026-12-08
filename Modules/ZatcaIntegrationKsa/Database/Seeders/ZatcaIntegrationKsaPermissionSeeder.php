<?php

namespace Modules\ZatcaIntegrationKsa\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ZatcaIntegrationKsaPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Role::query()->find(1) ?? Role::query()->where('name', 'Admin')->first();

        foreach ([
            'zatca.dashboard',
            'zatca.settings',
            'zatca.onboarding',
            'zatca.documents',
            'zatca.retry',
        ] as $name) {
            $permission = Permission::updateOrCreate(['name' => $name, 'guard_name' => 'web']);
            $admin?->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

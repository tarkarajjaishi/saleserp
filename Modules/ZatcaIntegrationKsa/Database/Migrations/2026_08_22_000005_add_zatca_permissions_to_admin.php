<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::query()->find(1) ?? Role::query()->where('name', 'Admin')->first();
        foreach ($this->permissions() as $name) {
            $permission = Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);

            $admin?->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (Role::query()->pluck('id') as $roleId) {
            cache()->forget("user_role_{$roleId}");
            cache()->forget("role_has_permissions_{$roleId}");
            cache()->forget("role_has_permissions_list{$roleId}");
        }
    }

    public function down(): void
    {
        // Permissions are intentionally retained to avoid deleting assignments
        // made by an administrator after installation.
    }

    private function permissions(): array
    {
        return [
            'zatca.dashboard',
            'zatca.settings',
            'zatca.onboarding',
            'zatca.documents',
            'zatca.retry',
        ];
    }
};

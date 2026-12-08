<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $roleIds = DB::transaction(function () {
            DB::table('permissions')->updateOrInsert(
                ['name' => 'module.cheque.access', 'guard_name' => 'web'],
                ['created_at' => now(), 'updated_at' => now()]
            );
            $permissionId = DB::table('permissions')
                ->where('name', 'module.cheque.access')->where('guard_name', 'web')->value('id');
            $legacyPermissionIds = DB::table('permissions')
                ->whereIn('name', ['sale-payment-index', 'purchases-index'])->pluck('id');
            $roleIds = DB::table('role_has_permissions')
                ->whereIn('permission_id', $legacyPermissionIds)->pluck('role_id')
                ->merge(DB::table('roles')->whereIn('id', [1, 2])->pluck('id'))
                ->unique()->reject(fn ($roleId) => (int) $roleId === 5);

            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'role_id' => $roleId, 'permission_id' => $permissionId,
                ]);
            }

            return $roleIds;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($roleIds as $roleId) {
            app(\App\Services\PermissionService::class)->clearRolePermissionsCache($roleId);
        }
    }

    public function down(): void
    {
        DB::transaction(function () {
            $permissionId = DB::table('permissions')
                ->where('name', 'module.cheque.access')->where('guard_name', 'web')->value('id');
            if ($permissionId) {
                DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
                DB::table('permissions')->where('id', $permissionId)->delete();
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

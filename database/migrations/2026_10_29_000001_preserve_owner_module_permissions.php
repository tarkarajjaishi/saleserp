<?php

use App\Services\ModuleRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions')
            || !Schema::hasTable('role_has_permissions')
            || !DB::table('roles')->where('id', 2)->exists()) {
            return;
        }

        // Owner previously had unconditional access. Materialize that access once
        // so later edits to the Owner module switches can be enforced normally.
        foreach (array_keys(ModuleRegistry::all()) as $module) {
            foreach (ModuleRegistry::permissionNames($module) as $name) {
                $permissionId = DB::table('permissions')->where('name', $name)
                    ->where('guard_name', 'web')->value('id');
                if (!$permissionId) {
                    $permissionId = DB::table('permissions')->insertGetId([
                        'name' => $name,
                        'guard_name' => 'web',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                DB::table('role_has_permissions')->updateOrInsert([
                    'role_id' => 2,
                    'permission_id' => $permissionId,
                ]);
            }
        }
        app('cache')->forget('spatie.permission.cache');
        app(\App\Services\PermissionService::class)->clearRolePermissionsCache(2);
    }

    public function down(): void
    {
        throw new RuntimeException('Owner module permission changes require an explicit downgrade review.');
    }
};

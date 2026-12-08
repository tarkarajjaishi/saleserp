<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Production must follow the recipe unless a role may override it (Admin/Owner by default). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->updateOrInsert(
            ['name' => 'production-override-recipe', 'guard_name' => 'web'],
            ['created_at' => now(), 'updated_at' => now()]
        );
        $permissionId = DB::table('permissions')->where('name', 'production-override-recipe')->where('guard_name', 'web')->value('id');
        foreach (DB::table('roles')->whereIn('id', [1, 2])->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
        foreach (DB::table('roles')->pluck('id') as $roleId) {
            app(\App\Services\PermissionService::class)->clearRolePermissionsCache($roleId);
        }
        app('cache')->forget('spatie.permission.cache');
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->where('name', 'production-override-recipe')->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};

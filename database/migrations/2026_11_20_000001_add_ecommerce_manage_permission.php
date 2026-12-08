<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Storefront administration (settings, theme, menus, pages, sliders, blog,
 * reviews, newsletter, delivery areas) was open to every role with eCommerce
 * module access, and that access is granted to all roles by default.
 * Admin and Owner keep it; other roles can be given it on the role page.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->updateOrInsert(
            ['name' => 'ecommerce.manage', 'guard_name' => 'web'],
            ['created_at' => now(), 'updated_at' => now()]
        );
        $permissionId = DB::table('permissions')->where('name', 'ecommerce.manage')->where('guard_name', 'web')->value('id');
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
        $ids = DB::table('permissions')->where('name', 'ecommerce.manage')->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app('cache')->forget('spatie.permission.cache');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate([
            'name' => 'sale-agent-report',
            'guard_name' => 'web',
        ]);

        foreach (Role::whereIn('id', [1, 2])->get() as $role) {
            if (!$role->hasPermissionTo($permission->name)) {
                $role->givePermissionTo($permission);
            }
        }

        app('cache')->forget('spatie.permission.cache');
    }

    public function down(): void
    {
        Permission::where('name', 'sale-agent-report')->where('guard_name', 'web')->delete();
        app('cache')->forget('spatie.permission.cache');
    }
};

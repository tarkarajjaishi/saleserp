<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_cost_changes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name');
            $table->string('product_code');
            $table->decimal('previous_cost', 30, 10)->nullable();
            $table->decimal('new_cost', 30, 10)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('source', 40);
            $table->string('source_document_type', 100)->nullable();
            $table->unsignedBigInteger('source_document_id')->nullable();
            $table->string('source_reference')->nullable();
            $table->timestamp('created_at');
            $table->index(['product_id', 'created_at']);
            $table->index(['source', 'created_at']);
            $table->index(['source_document_type', 'source_document_id'], 'product_cost_changes_document_index');
        });

        DB::table('permissions')->updateOrInsert(
            ['name' => 'product-cost-history', 'guard_name' => 'web'],
            ['updated_at' => now(), 'created_at' => now()]
        );

        $permissionId = DB::table('permissions')
            ->where('name', 'product-cost-history')
            ->where('guard_name', 'web')
            ->value('id');
        foreach (DB::table('roles')->whereIn('id', [1, 2])->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->updateOrInsert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }
        app('cache')->forget('spatie.permission.cache');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_cost_changes');
        $permissionIds = DB::table('permissions')
            ->where('name', 'product-cost-history')
            ->where('guard_name', 'web')
            ->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        if (Schema::hasTable('model_has_permissions')) {
            DB::table('model_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        app('cache')->forget('spatie.permission.cache');
    }
};

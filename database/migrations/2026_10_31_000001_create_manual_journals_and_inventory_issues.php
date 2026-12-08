<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('manual_journals', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->char('fingerprint', 64);
            $table->date('entry_date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->text('note');
            $table->unsignedBigInteger('journal_entry_id')->nullable()->unique();
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable()->unique();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_issues', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->char('fingerprint', 64);
            $table->date('issue_date');
            $table->unsignedBigInteger('warehouse_id');
            $table->string('purpose', 30);
            $table->unsignedBigInteger('expense_account_id');
            $table->text('note');
            $table->decimal('total_cost', 18, 4)->default(0);
            $table->unsignedBigInteger('journal_entry_id')->nullable()->unique();
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable()->unique();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->index(['warehouse_id', 'issue_date']);
        });
        Schema::create('inventory_issue_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inventory_issue_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('qty', 18, 4);
            $table->decimal('unit_cost', 18, 4);
            $table->decimal('total_cost', 18, 4);
            $table->timestamps();
            $table->foreign('inventory_issue_id')->references('id')->on('inventory_issues')->cascadeOnDelete();
            $table->index('product_id');
        });

        // No automatic grant to cashier/staff. An owner/admin must explicitly
        // grant rights to additional roles through the existing Roles UI.
        foreach (['accounting-manual-journal-view', 'accounting-manual-journal-post',
            'accounting-manual-journal-reverse', 'inventory-issue-view',
            'inventory-issue-post', 'inventory-issue-reverse'] as $name) {
            DB::table('permissions')->updateOrInsert(['name' => $name, 'guard_name' => 'web'], []);
        }
        $permissionIds = DB::table('permissions')->whereIn('name', [
            'accounting-manual-journal-view', 'accounting-manual-journal-post',
            'accounting-manual-journal-reverse', 'inventory-issue-view',
            'inventory-issue-post', 'inventory-issue-reverse',
        ])->where('guard_name', 'web')->pluck('id');
        foreach ([1, 2] as $roleId) {
            if (!DB::table('roles')->where('id', $roleId)->where('guard_name', 'web')->exists()) continue;
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $permissionId, 'role_id' => $roleId,
                ]);
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Financial history must be explicitly reviewed before a rollback;
        // never silently destroy posted journal-source or stock issue evidence.
        if (Schema::hasTable('manual_journals') && DB::table('manual_journals')->exists()) {
            throw new \RuntimeException('Manual journal history exists; rollback refused.');
        }
        if (Schema::hasTable('inventory_issues') && DB::table('inventory_issues')->exists()) {
            throw new \RuntimeException('Inventory issue history exists; rollback refused.');
        }
        Schema::dropIfExists('inventory_issue_lines');
        Schema::dropIfExists('inventory_issues');
        Schema::dropIfExists('manual_journals');
        // Keep permission definitions and role grants for safe operator review.
    }
};

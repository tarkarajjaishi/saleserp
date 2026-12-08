<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recurring_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no')->unique();
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('warehouse_id');
            $table->unsignedInteger('biller_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedInteger('created_by');
            $table->string('description');
            $table->text('notes')->nullable();
            $table->string('status', 16)->default('draft');
            $table->string('frequency', 16);
            $table->unsignedSmallInteger('interval_count')->default(1);
            $table->date('start_date');
            $table->date('first_invoice_date')->nullable();
            $table->date('next_invoice_date')->nullable();
            $table->date('end_date')->nullable();
            $table->unsignedInteger('max_occurrences')->nullable();
            $table->unsignedInteger('generated_count')->default(0);
            $table->unsignedSmallInteger('due_days')->default(0);
            $table->boolean('automatic')->default(true);
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->decimal('estimated_amount', 18, 4)->default(0);
            $table->timestamps();
            $table->index(['status', 'automatic', 'next_invoice_date'], 'recurring_due_index');
            $table->index(['warehouse_id', 'customer_id']);
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('biller_id')->references('id')->on('billers')->restrictOnDelete();
            $table->foreign('currency_id')->references('id')->on('currencies')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('recurring_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount', 18, 4)->default(0);
            $table->timestamps();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
        });

        Schema::create('recurring_invoice_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_invoice_id')->constrained()->restrictOnDelete();
            $table->date('billing_date');
            $table->date('service_period_start')->nullable();
            $table->date('service_period_end')->nullable();
            $table->unsignedInteger('sale_id')->nullable()->unique();
            $table->string('status', 16)->default('generated');
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['recurring_invoice_id', 'billing_date'], 'recurring_occurrence_unique');
            $table->foreign('sale_id')->references('id')->on('sales')->restrictOnDelete();
        });

        foreach (['recurring-view', 'recurring-create', 'recurring-edit', 'recurring-control', 'recurring-history'] as $name) {
            DB::table('permissions')->updateOrInsert(['name' => $name, 'guard_name' => 'web'], []);
        }
        $permissionIds = DB::table('permissions')->whereIn('name', ['recurring-view', 'recurring-create', 'recurring-edit', 'recurring-control', 'recurring-history'])->where('guard_name', 'web')->pluck('id');
        foreach ([1, 2] as $roleId) {
            if (!DB::table('roles')->where('id', $roleId)->where('guard_name', 'web')->exists()) continue;
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
        foreach ([
            'recurring_invoice_generated' => ['admin', 'customer'],
            'recurring_invoice_due' => ['customer'],
            'recurring_invoice_overdue' => ['admin', 'customer'],
            'recurring_invoice_completed' => ['admin'],
            'recurring_invoice_failed' => ['admin'],
        ] as $event => $recipients) {
            DB::table('notification_settings')->insertOrIgnore([
                'event' => $event,
                'notify_in_app' => false, 'notify_whatsapp' => false, 'notify_sms' => false,
                'notify_mail' => false, 'recipients' => json_encode($recipients),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasTable('recurring_invoice_occurrences') && DB::table('recurring_invoice_occurrences')->whereNotNull('sale_id')->exists()) {
            throw new RuntimeException('Recurring invoice history exists; rollback refused.');
        }
        Schema::dropIfExists('recurring_invoice_occurrences');
        Schema::dropIfExists('recurring_invoice_items');
        Schema::dropIfExists('recurring_invoices');
    }
};

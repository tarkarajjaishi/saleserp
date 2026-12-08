<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('recurring_invoices', function (Blueprint $table) {
            $table->string('exchange_rate_mode', 12)->default('fixed')->after('exchange_rate');
        });
        Schema::table('recurring_invoice_occurrences', function (Blueprint $table) {
            $table->unsignedInteger('generated_by')->nullable()->after('sale_id');
            $table->foreign('generated_by')->references('id')->on('users')->nullOnDelete();
        });
        Schema::create('recurring_invoice_installment_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('amount_type', 12);
            $table->decimal('amount_value', 18, 4);
            $table->unsignedSmallInteger('due_offset_months');
            $table->unsignedSmallInteger('due_offset_days');
            $table->timestamps();
            $table->unique(['recurring_invoice_id', 'sequence'], 'recurring_installment_rule_order');
        });
        Schema::table('installments', function (Blueprint $table) {
            // payment_date is overwritten with the actual payment date by the existing payment flow.
            $table->date('scheduled_due_date')->nullable()->after('payment_date');
        });
    }

    public function down(): void
    {
        if (DB::table('recurring_invoices')->where('exchange_rate_mode', 'current')->exists()
            || DB::table('recurring_invoice_installment_rules')->exists()
            || DB::table('recurring_invoice_occurrences')->whereNotNull('generated_by')->exists()
            || DB::table('installments')->whereNotNull('scheduled_due_date')->exists()) {
            throw new RuntimeException('Recurring installment or generation history exists; rollback refused.');
        }
        Schema::table('installments', fn (Blueprint $table) => $table->dropColumn('scheduled_due_date'));
        Schema::dropIfExists('recurring_invoice_installment_rules');
        Schema::table('recurring_invoice_occurrences', function (Blueprint $table) {
            $table->dropForeign(['generated_by']);
            $table->dropColumn('generated_by');
        });
        Schema::table('recurring_invoices', fn (Blueprint $table) => $table->dropColumn('exchange_rate_mode'));
    }
};

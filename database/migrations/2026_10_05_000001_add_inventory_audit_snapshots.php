<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adjustments', function (Blueprint $table) {
            // Legacy stock_counts.id is INT UNSIGNED, not BIGINT.
            $table->unsignedInteger('stock_count_id')->nullable()->after('warehouse_id');
            $table->foreign('stock_count_id')->references('id')->on('stock_counts')->nullOnDelete();
        });

        Schema::table('product_transfer', function (Blueprint $table) {
            $table->decimal('base_qty', 20, 6)->nullable()->after('qty');
            $table->string('unit_operator', 1)->nullable()->after('purchase_unit_id');
            $table->decimal('unit_operation_value', 20, 6)->nullable()->after('unit_operator');
        });

        DB::statement(<<<'SQL'
            UPDATE product_transfer pt
            JOIN units u ON u.id = pt.purchase_unit_id
            SET pt.base_qty = CASE
                    WHEN u.operator = '*' THEN pt.qty * u.operation_value
                    ELSE pt.qty / NULLIF(u.operation_value, 0)
                END,
                pt.unit_operator = u.operator,
                pt.unit_operation_value = u.operation_value
            WHERE pt.base_qty IS NULL
        SQL);

        // Existing Repair rows used two-decimal quantities. Widening is lossless and
        // aligns persistence with the application's four-decimal inventory contract.
        DB::statement('ALTER TABLE service_job_items MODIFY quantity DECIMAL(15,4) NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE service_job_items MODIFY quantity DECIMAL(10,2) NOT NULL');
        Schema::table('product_transfer', function (Blueprint $table) {
            $table->dropColumn(['base_qty', 'unit_operator', 'unit_operation_value']);
        });
        Schema::table('adjustments', function (Blueprint $table) {
            $table->dropForeign(['stock_count_id']);
            $table->dropColumn('stock_count_id');
        });
    }
};

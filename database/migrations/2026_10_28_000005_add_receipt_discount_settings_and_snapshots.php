<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Use the tenant connection selected by the existing migration runner.
        // Existing receipts stay null: today's catalog cannot recover old prices.
        if (Schema::hasTable('product_sales') && !Schema::hasColumn('product_sales', 'receipt_pricing_snapshot')) {
            Schema::table('product_sales', function (Blueprint $table): void {
                $table->json('receipt_pricing_snapshot')->nullable();
            });
        }
        if (Schema::hasTable('pos_setting') && !Schema::hasColumn('pos_setting', 'show_item_discounts')) {
            Schema::table('pos_setting', function (Blueprint $table): void {
                $table->boolean('show_item_discounts')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_sales', 'receipt_pricing_snapshot')
            && DB::table('product_sales')->whereNotNull('receipt_pricing_snapshot')->exists()) {
            throw new RuntimeException('Receipt price snapshots are in use. Keep this additive migration to preserve historical receipts.');
        }
        if (Schema::hasColumn('product_sales', 'receipt_pricing_snapshot')) {
            Schema::table('product_sales', fn (Blueprint $table) => $table->dropColumn('receipt_pricing_snapshot'));
        }
        if (Schema::hasColumn('pos_setting', 'show_item_discounts')) {
            Schema::table('pos_setting', fn (Blueprint $table) => $table->dropColumn('show_item_discounts'));
        }
    }
};

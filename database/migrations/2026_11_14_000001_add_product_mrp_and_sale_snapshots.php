<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('mrp_enabled')->default(false);
            $table->decimal('mrp_price', 20, 10)->nullable();
        });
        Schema::table('product_sales', function (Blueprint $table): void {
            $table->decimal('mrp_unit_price', 20, 10)->nullable();
            $table->decimal('mrp_selling_unit_price', 20, 10)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('product_sales')->whereNotNull('mrp_unit_price')->exists()
            || DB::table('products')->where('mrp_enabled', true)->exists()) {
            throw new RuntimeException('MRP values are in use and must be retained for historical invoices.');
        }
        Schema::table('product_sales', function (Blueprint $table): void {
            $table->dropColumn(['mrp_unit_price', 'mrp_selling_unit_price']);
        });
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['mrp_enabled', 'mrp_price']);
        });
    }
};

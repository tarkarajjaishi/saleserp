<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_sales', function (Blueprint $table): void {
            $table->decimal('mrp_base_unit_price', 20, 10)->nullable()->after('mrp_selling_unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('product_sales', function (Blueprint $table): void {
            $table->dropColumn('mrp_base_unit_price');
        });
    }
};

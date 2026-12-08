<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('product_warehouse') || Schema::hasIndex('product_warehouse', 'product_warehouse_pos_catalog_idx')) {
            return;
        }

        Schema::table('product_warehouse', function (Blueprint $table) {
            $table->index(
                ['product_id', 'warehouse_id', 'variant_id'],
                'product_warehouse_pos_catalog_idx'
            );
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('product_warehouse') || !Schema::hasIndex('product_warehouse', 'product_warehouse_pos_catalog_idx')) {
            return;
        }

        Schema::table('product_warehouse', function (Blueprint $table) {
            $table->dropIndex('product_warehouse_pos_catalog_idx');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_import_cost_allocations', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id');
            $table->string('source_line_key', 100);
            $table->unsignedBigInteger('import_stock_layer_id')->nullable();
            $table->unsignedInteger('warehouse_id');
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('variant_id')->nullable();
            $table->unsignedInteger('product_batch_id')->nullable();
            $table->decimal('consumed_qty', 18, 4);
            $table->decimal('allocated_qty', 18, 4)->default(0);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('total_cost', 18, 4)->default(0);
            $table->decimal('goods_cost', 18, 4)->default(0);
            $table->decimal('landed_cost', 18, 4)->default(0);
            $table->timestamps();

            $table->index(['source_type', 'source_id'], 'inv_imp_source_idx');
            $table->index(['source_type', 'source_id', 'source_line_key'], 'inv_imp_source_line_idx');
            $table->index(['warehouse_id', 'product_id', 'variant_id', 'product_batch_id'], 'inv_imp_identity_idx');
            $table->index('import_stock_layer_id', 'inv_imp_layer_idx');
            $table->foreign('import_stock_layer_id', 'fk_inv_imp_layer')
                ->references('id')->on('import_stock_layers')->restrictOnDelete();
        });

        // Damage previously rounded quantities and costs to two decimals even
        // though the inventory and imported-layer contracts both support four.
        DB::statement('ALTER TABLE product_damage_stocks MODIFY qty DECIMAL(15,4) NOT NULL');
        DB::statement('ALTER TABLE product_damage_stocks MODIFY unit_cost DECIMAL(18,4) NOT NULL DEFAULT 0');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE product_damage_stocks MODIFY qty DECIMAL(10,2) NOT NULL');
        DB::statement('ALTER TABLE product_damage_stocks MODIFY unit_cost DECIMAL(15,2) NOT NULL DEFAULT 0');
        Schema::dropIfExists('inventory_import_cost_allocations');
    }
};

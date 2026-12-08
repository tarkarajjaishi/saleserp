<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('purchase_product_return', function (Blueprint $table) {
            $table->unsignedInteger('product_purchase_id')->nullable()->after('return_id');
            $table->index('product_purchase_id', 'ppr_product_purchase_idx');
            $table->foreign('product_purchase_id', 'ppr_product_purchase_fk')
                ->references('id')->on('product_purchases')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_product_return', function (Blueprint $table) {
            $table->dropForeign('ppr_product_purchase_fk');
            $table->dropIndex('ppr_product_purchase_idx');
            $table->dropColumn('product_purchase_id');
        });
    }
};

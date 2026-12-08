<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_exchanges', function (Blueprint $table) {
            $table->unsignedInteger('source_product_sale_id')->nullable()->after('exchange_id')->index();
            $table->unsignedInteger('product_batch_id')->nullable()->after('variant_id')->index();
            $table->text('imei_number')->nullable()->after('product_batch_id');
        });
    }

    public function down(): void
    {
        Schema::table('product_exchanges', function (Blueprint $table) {
            $table->dropIndex(['source_product_sale_id']);
            $table->dropIndex(['product_batch_id']);
            $table->dropColumn(['source_product_sale_id', 'product_batch_id', 'imei_number']);
        });
    }
};

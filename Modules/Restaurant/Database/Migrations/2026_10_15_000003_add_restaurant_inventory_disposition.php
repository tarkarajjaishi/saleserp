<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('product_sales', 'restaurant_consumption')) {
            Schema::table('product_sales', fn (Blueprint $t) => $t->json('restaurant_consumption')->nullable());
        }
        if (!Schema::hasColumn('product_returns', 'inventory_disposition')) {
            Schema::table('product_returns', fn (Blueprint $t) => $t->json('inventory_disposition')->nullable());
        }
        if (!Schema::hasTable('restaurant_inventory_dispositions')) {
            Schema::create('restaurant_inventory_dispositions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('sale_id')->index();
                $t->unsignedBigInteger('product_sale_id')->index();
                $t->unsignedBigInteger('return_id')->nullable()->index();
                $t->unsignedBigInteger('product_return_id')->nullable();
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->string('event', 32);
                $t->json('evidence');
                $t->timestamp('created_at');
            });
        }
        // No historical backfill: a current recipe is not evidence of consumption.
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_inventory_dispositions');
        if (Schema::hasColumn('product_returns', 'inventory_disposition')) Schema::table('product_returns', fn (Blueprint $t) => $t->dropColumn('inventory_disposition'));
        if (Schema::hasColumn('product_sales', 'restaurant_consumption')) Schema::table('product_sales', fn (Blueprint $t) => $t->dropColumn('restaurant_consumption'));
    }
};

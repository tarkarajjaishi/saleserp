<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('product_sales', 'kitchen_context')) {
            Schema::table('product_sales', fn (Blueprint $table) => $table->json('kitchen_context')->nullable());
        }
        // A current table is not proof of an old ticket's issued location.
        // Legacy rows remain null rather than fabricating historical evidence.
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_sales', 'kitchen_context')) {
            Schema::table('product_sales', fn (Blueprint $table) => $table->dropColumn('kitchen_context'));
        }
    }
};

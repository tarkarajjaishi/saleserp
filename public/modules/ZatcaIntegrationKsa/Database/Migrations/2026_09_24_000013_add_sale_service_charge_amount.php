<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Core Sale already exposes this attribute, but the inspected migration
        // set did not install it. Preserve installations that already have it.
        if (Schema::hasTable('sales') && !Schema::hasColumn('sales', 'service_charge')) {
            Schema::table('sales', fn (Blueprint $table) => $table->decimal('service_charge', 16, 2)->nullable());
        }
    }

    public function down(): void
    {
        // Keep historical financial amounts and any pre-existing core column.
        // Disabling/uninstalling the optional module must not erase sale data.
    }
};

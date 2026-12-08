<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sales', 'ecommerce_stock_tracked')) {
            Schema::table('sales', function (Blueprint $table): void {
                $table->boolean('ecommerce_stock_tracked')->nullable()->after('ecommerce_inventory_restored_at');
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Ecommerce stock tracking is required to restore historical orders safely.');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedInteger('sale_exchange_id')->nullable()->after('sale_id');
            $table->unique('sale_exchange_id', 'payments_sale_exchange_unique');
            $table->foreign('sale_exchange_id', 'payments_sale_exchange_fk')
                ->references('id')->on('sale_exchanges')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign('payments_sale_exchange_fk');
            $table->dropUnique('payments_sale_exchange_unique');
            $table->dropColumn('sale_exchange_id');
        });
    }
};

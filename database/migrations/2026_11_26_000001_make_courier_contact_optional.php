<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The courier form marks phone and address optional (API couriers often have
    // neither), but the original columns were NOT NULL, so a blank field failed
    // with a server error. Redx also had no column for its API token.
    public function up(): void
    {
        if (!Schema::hasTable('couriers')) {
            return;
        }

        Schema::table('couriers', function (Blueprint $table) {
            $table->string('phone_number')->nullable()->change();
            $table->text('address')->nullable()->change();
        });

        if (!Schema::hasColumn('couriers', 'api_token')) {
            Schema::table('couriers', function (Blueprint $table) {
                $table->text('api_token')->nullable()->after('base_url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('couriers', 'api_token')) {
            Schema::table('couriers', function (Blueprint $table) {
                $table->dropColumn('api_token');
            });
        }
    }
};

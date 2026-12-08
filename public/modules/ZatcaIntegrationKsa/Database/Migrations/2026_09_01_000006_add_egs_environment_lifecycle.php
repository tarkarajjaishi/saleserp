<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('zatca_egs_units')) {
            return;
        }

        Schema::table('zatca_egs_units', function (Blueprint $table): void {
            if (! Schema::hasColumn('zatca_egs_units', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('warehouse_id');
            }
            if (! Schema::hasColumn('zatca_egs_units', 'retired_at')) {
                $table->dateTime('retired_at')->nullable()->after('activation_at');
            }
        });

        // The original schema allowed only one row per warehouse. Production
        // rollout needs separate immutable Sandbox, Simulation and Production
        // credential records so historical documents keep the correct EGS.
        Schema::table('zatca_egs_units', function (Blueprint $table): void {
            $table->dropUnique('zatca_egs_units_warehouse_id_unique');
            $table->unique(
                ['warehouse_id', 'environment'],
                'zatca_egs_warehouse_environment_unique'
            );
            $table->index(
                ['warehouse_id', 'is_active'],
                'zatca_egs_warehouse_active_index'
            );
        });

        // Existing installations had exactly one row per warehouse; preserve
        // that row as the currently selected EGS.
        DB::table('zatca_egs_units')->update([
            'is_active' => true,
            'retired_at' => null,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('zatca_egs_units')) {
            return;
        }

        Schema::table('zatca_egs_units', function (Blueprint $table): void {
            $table->dropUnique('zatca_egs_warehouse_environment_unique');
            $table->dropIndex('zatca_egs_warehouse_active_index');
            $table->dropColumn(['is_active', 'retired_at']);
            $table->unique('warehouse_id');
        });
    }
};

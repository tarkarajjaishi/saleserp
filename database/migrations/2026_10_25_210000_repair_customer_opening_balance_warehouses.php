<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sales') || !Schema::hasTable('warehouses')
            || !Schema::hasColumn('sales', 'warehouse_id')
            || !Schema::hasColumn('sales', 'sale_type')) {
            return;
        }

        $warehouseId = DB::table('warehouses')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('id');

        if (!$warehouseId) {
            return;
        }

        DB::table('sales')
            ->whereRaw('LOWER(sale_type) = ?', ['opening balance'])
            ->where(function ($query) {
                $query->whereNull('warehouse_id')
                    ->orWhereNotExists(function ($warehouseQuery) {
                        $warehouseQuery->selectRaw('1')
                            ->from('warehouses')
                            ->whereColumn('warehouses.id', 'sales.warehouse_id')
                            ->where('warehouses.is_active', true);
                    });
            })
            ->update(['warehouse_id' => (int) $warehouseId]);
    }

    public function down(): void
    {
        // Deliberately irreversible: restoring broken warehouse references would
        // make existing customer opening receivables uncollectable again.
    }
};

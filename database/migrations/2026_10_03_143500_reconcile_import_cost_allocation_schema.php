<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Some installations already recorded the original September import-cost
        // migrations before later columns were added to those create migrations.
        // Laravel will not rerun an already-recorded migration, so reconcile the
        // deployed schema forward without touching existing data.
        $this->reconcileSaleAllocations();
        $this->reconcileReturnAllocations();
        $this->reconcileAdjustmentAllocations();
        $this->reconcilePurchaseReturnAllocations();
    }

    private function reconcileSaleAllocations(): void
    {
        if (!Schema::hasTable('sale_import_cost_allocations')) {
            return;
        }

        Schema::table('sale_import_cost_allocations', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_import_cost_allocations', 'goods_cost')) {
                $table->decimal('goods_cost', 18, 4)->default(0);
            }
            if (!Schema::hasColumn('sale_import_cost_allocations', 'landed_cost')) {
                $table->decimal('landed_cost', 18, 4)->default(0);
            }
            if (!Schema::hasColumn('sale_import_cost_allocations', 'selling_price')) {
                $table->decimal('selling_price', 14, 4)->default(0);
            }
            if (!Schema::hasColumn('sale_import_cost_allocations', 'revenue')) {
                $table->decimal('revenue', 14, 4)->default(0);
            }
            if (!Schema::hasColumn('sale_import_cost_allocations', 'realized_gross_profit')) {
                $table->decimal('realized_gross_profit', 14, 4)->default(0);
            }
            if (!Schema::hasColumn('sale_import_cost_allocations', 'currency_id')) {
                $table->unsignedInteger('currency_id')->nullable();
            }
        });
    }

    private function reconcileReturnAllocations(): void
    {
        if (!Schema::hasTable('return_import_cost_allocations')) {
            return;
        }

        Schema::table('return_import_cost_allocations', function (Blueprint $table) {
            if (!Schema::hasColumn('return_import_cost_allocations', 'goods_cost_restored')) {
                $table->decimal('goods_cost_restored', 18, 4)->default(0);
            }
            if (!Schema::hasColumn('return_import_cost_allocations', 'landed_cost_restored')) {
                $table->decimal('landed_cost_restored', 18, 4)->default(0);
            }
            if (!Schema::hasColumn('return_import_cost_allocations', 'revenue_reversed')) {
                $table->decimal('revenue_reversed', 18, 4)->default(0);
            }
        });
    }

    private function reconcileAdjustmentAllocations(): void
    {
        if (!Schema::hasTable('adjustment_import_cost_allocations')) {
            return;
        }

        Schema::table('adjustment_import_cost_allocations', function (Blueprint $table) {
            if (!Schema::hasColumn('adjustment_import_cost_allocations', 'goods_cost')) {
                $table->decimal('goods_cost', 18, 4)->default(0);
            }
            if (!Schema::hasColumn('adjustment_import_cost_allocations', 'landed_cost')) {
                $table->decimal('landed_cost', 18, 4)->default(0);
            }
        });
    }

    private function reconcilePurchaseReturnAllocations(): void
    {
        if (!Schema::hasTable('purchase_return_import_cost_allocations')) {
            return;
        }

        Schema::table('purchase_return_import_cost_allocations', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_return_import_cost_allocations', 'goods_cost')) {
                $table->decimal('goods_cost', 18, 4)->default(0);
            }
            if (!Schema::hasColumn('purchase_return_import_cost_allocations', 'landed_cost')) {
                $table->decimal('landed_cost', 18, 4)->default(0);
            }
        });
    }

    public function down(): void
    {
        // Intentionally non-destructive. This migration only reconciles columns
        // that current SalePro code already expects and may contain live data.
    }
};

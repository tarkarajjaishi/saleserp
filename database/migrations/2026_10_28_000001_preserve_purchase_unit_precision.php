<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Refuse an unexpected customized schema whose existing values would be
        // narrowed by this migration. All checks run before any DDL executes.
        foreach ([['product_purchases', 'net_unit_price'], ['product_purchases', 'net_unit_margin'], ['products', 'profit_margin']] as [$table, $column]) {
            if (Schema::hasColumn($table, $column) && DB::table($table)
                ->whereRaw("ABS({$column}) >= 100000000000000 OR {$column} <> ROUND({$column}, 10)")->exists()) {
                throw new RuntimeException('Existing customized price or margin values exceed the purchase precision schema. Review them before migrating.');
            }
        }
        if (Schema::hasColumn('purchases', 'total_qty') && DB::table('purchases')
            ->whereRaw('ABS(total_qty) >= 1000000000000000000 OR total_qty <> ROUND(total_qty, 6)')->exists()) {
            throw new RuntimeException('Existing customized purchase quantities exceed the precision schema. Review them before migrating.');
        }
        if (Schema::hasTable('product_purchases')) {
            Schema::table('product_purchases', function (Blueprint $table) {
                if (Schema::hasColumn('product_purchases', 'net_unit_price')) {
                    $table->decimal('net_unit_price', 24, 10)->default(0)->change();
                }
                if (Schema::hasColumn('product_purchases', 'net_unit_margin')) {
                    $table->decimal('net_unit_margin', 24, 10)->default(0)->change();
                }
                // Historical amounts are not inferred or backfilled. Existing
                // rows retain NULL snapshots and their authoritative totals.
                if (!Schema::hasColumn('product_purchases', 'raw_unit_cost')) {
                    $table->decimal('raw_unit_cost', 24, 10)->nullable();
                }
                if (!Schema::hasColumn('product_purchases', 'unit_discount')) {
                    $table->decimal('unit_discount', 24, 10)->nullable();
                }
                if (!Schema::hasColumn('product_purchases', 'tax_method_snapshot')) {
                    $table->unsignedTinyInteger('tax_method_snapshot')->nullable();
                }
            });
        }
        if (Schema::hasColumn('purchases', 'total_qty')) {
            Schema::table('purchases', fn (Blueprint $table) => $table->decimal('total_qty', 24, 6)->change());
        }
        if (Schema::hasColumn('products', 'profit_margin')) {
            Schema::table('products', fn (Blueprint $table) => $table->decimal('profit_margin', 24, 10)->default(0)->change());
        }
    }

    public function down(): void
    {
        // Reverting a schema must not silently round prices, discard a raw cost
        // snapshot, or truncate fractional inventory quantities.
        foreach ([['product_purchases', 'net_unit_price'], ['product_purchases', 'net_unit_margin'], ['products', 'profit_margin']] as [$table, $column]) {
            if (Schema::hasColumn($table, $column) && DB::table($table)
                ->whereRaw("ABS({$column}) >= 1000000 OR {$column} <> ROUND({$column}, 2)")->exists()) {
                throw new RuntimeException('Cannot roll back purchase precision while higher-precision prices or margins exist. Restore a pre-update backup instead.');
            }
        }
        if (Schema::hasColumn('purchases', 'total_qty') && DB::table('purchases')
            ->whereRaw('total_qty <> ROUND(total_qty, 0) OR total_qty > 2147483647 OR total_qty < -2147483648')->exists()) {
            throw new RuntimeException('Cannot roll back purchase precision while fractional or large purchase quantities exist.');
        }
        foreach (['raw_unit_cost', 'unit_discount', 'tax_method_snapshot'] as $column) {
            if (Schema::hasColumn('product_purchases', $column) && DB::table('product_purchases')->whereNotNull($column)->exists()) {
                throw new RuntimeException('Cannot discard persisted purchase cost snapshots. Restore a pre-update backup instead.');
            }
        }
        if (Schema::hasTable('product_purchases')) {
            Schema::table('product_purchases', function (Blueprint $table) {
                foreach (['net_unit_price', 'net_unit_margin'] as $column) {
                    if (Schema::hasColumn('product_purchases', $column)) $table->decimal($column, 8, 2)->default(0)->change();
                }
                foreach (['raw_unit_cost', 'unit_discount', 'tax_method_snapshot'] as $column) {
                    if (Schema::hasColumn('product_purchases', $column)) $table->dropColumn($column);
                }
            });
        }
        if (Schema::hasColumn('purchases', 'total_qty')) {
            Schema::table('purchases', fn (Blueprint $table) => $table->integer('total_qty')->change());
        }
        if (Schema::hasColumn('products', 'profit_margin')) {
            Schema::table('products', fn (Blueprint $table) => $table->decimal('profit_margin', 8, 2)->default(0)->change());
        }
    }
};

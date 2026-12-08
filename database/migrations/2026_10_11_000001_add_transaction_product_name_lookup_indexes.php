<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Ordinary B-trees for product and variant prefix lookup. This is a one-time
    // migration with an index build; run off-peak on very large catalogues.
    private function hasIndex(string $table, string $name): bool
    {
        // Both identifiers are fixed below, not supplied by a request.
        return count(DB::select('SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = ?', [$name])) > 0;
    }

    public function up(): void
    {
        if (! $this->hasIndex('product_variants', 'idx_product_variants_product_code')) {
            Schema::table('product_variants', static function (Blueprint $table) {
                $table->index(['product_id', 'item_code'], 'idx_product_variants_product_code');
            });
        }
        if (! $this->hasIndex('products', 'idx_products_variant_name_prefix')) {
            Schema::table('products', static function (Blueprint $table) {
                $table->index(['is_variant', 'name'], 'idx_products_variant_name_prefix');
            });
        }
        if (! $this->hasIndex('products', 'idx_products_name_prefix')) {
            Schema::table('products', static function (Blueprint $table) {
                $table->index('name', 'idx_products_name_prefix');
            });
        }
    }

    public function down(): void
    {
        if ($this->hasIndex('product_variants', 'idx_product_variants_product_code')) {
            Schema::table('product_variants', static function (Blueprint $table) {
                $table->dropIndex('idx_product_variants_product_code');
            });
        }
        if ($this->hasIndex('products', 'idx_products_variant_name_prefix')) {
            Schema::table('products', static function (Blueprint $table) {
                $table->dropIndex('idx_products_variant_name_prefix');
            });
        }
        if ($this->hasIndex('products', 'idx_products_name_prefix')) {
            Schema::table('products', static function (Blueprint $table) {
                $table->dropIndex('idx_products_name_prefix');
            });
        }
    }
};

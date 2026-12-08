<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Conservative, uncached capability check: unavailable metadata means universal search. */
class OptimizedProductSearchAvailability
{
    public function isSupported(): bool
    {
        $connection = DB::connection();
        if (!in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) return false;
        // Check freshness first; unavailable builds need no catalogue metadata queries.
        app(ProductSearchIndexReadiness::class)->captureReadyGeneration();
        $triggers = $connection->table('information_schema.TRIGGERS')->useWritePdo()
            ->whereRaw('TRIGGER_SCHEMA = DATABASE()')->where('EVENT_OBJECT_TABLE', 'products')
            ->where('ACTION_TIMING', 'AFTER')->whereIn('TRIGGER_NAME', [
                'trg_salepro_search_grams_ai', 'trg_salepro_search_grams_au', 'trg_salepro_search_grams_ad',
            ])->pluck('EVENT_MANIPULATION', 'TRIGGER_NAME')->all();
        foreach (['ai' => 'INSERT', 'au' => 'UPDATE', 'ad' => 'DELETE'] as $suffix => $event) {
            if (($triggers['trg_salepro_search_grams_'.$suffix] ?? null) !== $event) return false;
        }
        $indexes = $connection->table('information_schema.STATISTICS')->useWritePdo()
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->whereIn('TABLE_NAME', ['products', 'product_variants', 'product_name_search_bigrams'])
            ->orderBy('SEQ_IN_INDEX')->get(['TABLE_NAME', 'INDEX_NAME', 'COLUMN_NAME']);
        $actual = [];
        foreach ($indexes as $index) $actual[$index->TABLE_NAME.'.'.$index->INDEX_NAME][] = $index->COLUMN_NAME;
        foreach ([
            'products.idx_products_name_prefix' => ['name'],
            'products.idx_products_variant_name_prefix' => ['is_variant', 'name'],
            'product_variants.idx_product_variants_item_code' => ['item_code'],
            'product_variants.idx_product_variants_product_code' => ['product_id', 'item_code'],
            'product_name_search_bigrams.PRIMARY' => ['gram', 'product_id'],
            'product_name_search_bigrams.idx_product_name_gram_product' => ['product_id'],
        ] as $index => $columns) {
            if (($actual[$index] ?? null) !== $columns) return false;
        }
        return true;
    }
}

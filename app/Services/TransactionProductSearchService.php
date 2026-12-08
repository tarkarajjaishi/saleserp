<?php

namespace App\Services;

use App\Exceptions\ProductSearchIndexUnavailable;
use Illuminate\Database\QueryException;

/** Purchase discovery always has a conventional-query fallback. */
class TransactionProductSearchService
{
    public function forPurchase(string $term, int $limit = 24): array
    {
        if (config('salepro_product_search.backend') === 'auto') {
            try {
                if (app(OptimizedProductSearchAvailability::class)->isSupported()) {
                    return app(OptimizedProductSearchService::class)->forPurchase($term, $limit);
                }
            } catch (ProductSearchIndexUnavailable | QueryException $e) {
                // Discard the entire optimized result, including a generation
                // invalidated during discovery. Never merge a partial result.
            }
        }
        return app(UniversalProductSearchService::class)->forPurchase($term, $limit);
    }
}

<?php

namespace App\Services;

use App\Models\Product;

/** Ordinary indexes help codes/prefixes; literal interior searches can scan products. */
class UniversalProductSearchService extends PurchaseProductSearchBackend
{
    protected function collectWordPrefix(array &$matches, string $term, int $limit): void
    {
        $literal = '%' . $this->escapeLike($term) . '%';
        foreach ([false, true] as $variant) {
            if (count($matches) >= $limit) return;
            $query = Product::query()->useWritePdo()->activeStandard()
                ->whereRaw("products.name LIKE ? ESCAPE '!'", [$literal]);
            if ($variant) {
                $query->where('products.is_variant', 1)->whereExists(function ($sub) use ($matches) {
                    $sub->selectRaw('1')->from('product_variants')
                        ->whereColumn('product_variants.product_id', 'products.id');
                    $this->excludeSelectedVariants($sub, $matches, 'product_variants');
                });
            } else {
                $this->excludeSelectedProducts($query, $matches, 'products');
                $query->where(function ($q) { $q->whereNull('products.is_variant')->orWhere('products.is_variant', 0); });
            }
            foreach ($query->orderBy('products.id')->limit($limit - count($matches))->get(['id','name','code']) as $p) {
                $this->appendProduct($matches, $p, $variant, $limit);
                if (count($matches) >= $limit) return;
            }
        }
    }
}

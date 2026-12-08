<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/** Shared selection identities, eligibility and stable ranking for both engines. */
abstract class PurchaseProductSearchBackend
{
    /** @return array<int, array<string, mixed>> */
    public function forPurchase(string $term, int $limit = 24): array
    {
        $term = trim($term);
        $length = mb_strlen($term);
        if ($length === 0 || $length > 120) return [];
        $limit = max(1, min(30, $limit));
        $escaped = $this->escapeLike($term);
        $matches = [];

        // A barcode/scanner code may legitimately be a single character.
        $this->collectCode($matches, '=', $term, $limit);
        if ($matches || $length === 1) return array_values(array_slice($matches, 0, $limit));

        $this->collectCode($matches, 'LIKE', $escaped . '%', $limit);
        $this->collectNamePrefix($matches, $escaped . '%', $limit);
        if (count($matches) < $limit) {
            $this->collectWordPrefix($matches, $term, $limit);
        }
        return array_values(array_slice($matches, 0, $limit));
    }

    /** Escape literal wildcard characters with a mode-independent SQL escape. */
    protected function escapeLike(string $term): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
    }

    /** @param array<string, array<string,mixed>> $matches */
    protected function collectCode(array &$matches, string $operator, string $value, int $limit): void
    {
        $products = Product::query()->useWritePdo()->activeStandard()
            ->where(function ($q) { $q->whereNull('is_variant')->orWhere('is_variant', 0); });
        if ($operator === 'LIKE') $products->whereRaw("products.code LIKE ? ESCAPE '!'", [$value]);
        else $products->where('products.code', '=', $value);
        $this->excludeSelectedProducts($products, $matches, 'products');
        $products = $products->orderBy('code')->orderBy('id')->limit($limit - count($matches))
            ->get(['id','name','code']);
        foreach ($products as $p) $this->append($matches, $this->row($p->id, $p->name, $p->code, false), $limit);
        if (count($matches) >= $limit) return;

        $variants = DB::table('product_variants')->useWritePdo()
            ->whereExists(function ($q) {
                $q->selectRaw('1')->from('products')
                    ->whereColumn('products.id','product_variants.product_id')
                    ->where('products.is_active',1)->where('products.type','standard')
                    ->where('products.is_variant',1);
            })
            ->when($operator === 'LIKE', fn ($q) => $q->whereRaw("product_variants.item_code LIKE ? ESCAPE '!'", [$value]))
            ->when($operator !== 'LIKE', fn ($q) => $q->where('product_variants.item_code', '=', $value))
            ->orderBy('item_code')->orderBy('product_id')->distinct();
        if ($this->usesOptimizedIndexes()) $variants->fromRaw('`product_variants` FORCE INDEX (`idx_product_variants_item_code`)');
        $this->excludeSelectedVariants($variants, $matches, 'product_variants');
        $variants = $variants->limit($limit - count($matches))->get(['product_id','item_code']);
        if ($variants->isEmpty()) return;
        $names = Product::query()->useWritePdo()->whereIn('id',$variants->pluck('product_id')->all())->pluck('name','id');
        foreach ($variants as $v) {
            if (isset($names[$v->product_id])) $this->append($matches,
                $this->row($v->product_id,$names[$v->product_id],$v->item_code,true),$limit);
        }
    }

    /** @param array<string,array<string,mixed>> $matches */
    protected function collectNamePrefix(array &$matches, string $prefix, int $limit): void
    {
        foreach ([false,true] as $variant) {
            if (count($matches) >= $limit) return;
            $q = Product::query()->useWritePdo()->activeStandard();
            $index = $variant ? 'idx_products_variant_name_prefix' : 'idx_products_name_prefix';
            if ($this->usesOptimizedIndexes()) $q->getQuery()->fromRaw('`products` FORCE INDEX (`'.$index.'`)');
            $q->whereRaw("products.name LIKE ? ESCAPE '!'", [$prefix])->orderBy('products.name')->orderBy('products.id');
            if ($variant) {
                $q->where('products.is_variant',1)->whereExists(function ($sub) use ($matches) {
                    $sub->selectRaw('1')->from('product_variants')
                        ->whereColumn('product_variants.product_id','products.id');
                    $this->excludeSelectedVariants($sub, $matches, 'product_variants');
                });
            } else {
                $this->excludeSelectedProducts($q, $matches, 'products');
                $q->where(function ($sub) { $sub->whereNull('products.is_variant')
                    ->orWhere('products.is_variant',0); });
            }
            foreach ($q->limit($limit - count($matches))->get(['products.id','products.name','products.code']) as $p) {
                $this->appendProduct($matches,$p,$variant,$limit);
                if (count($matches) >= $limit) return;
            }
        }
    }

    /** @param array<string,array<string,mixed>> $matches */
    protected function appendProduct(array &$matches, object $product, bool $variant, int $limit): void
    {
        if (!$variant) {
            $this->append($matches,$this->row($product->id,$product->name,$product->code,false),$limit);
            return;
        }
        $children = ProductVariant::query()->useWritePdo()->where('product_id',$product->id);
        $this->excludeSelectedVariants($children, $matches, 'product_variants');
        $codes = $children->distinct()->orderBy('item_code')->limit($limit - count($matches))->pluck('item_code');
        foreach ($codes as $code) {
            if (count($matches) >= $limit) return;
            $this->append($matches,$this->row($product->id,$product->name,$code,true),$limit);
        }
    }

    /** @param array<string,array<string,mixed>> $matches */
    protected function append(array &$matches, array $row, int $limit): void
    {
        if (count($matches) >= $limit) return;
        $key = $row['product_id'].':'.($row['variant']?'v:':'p:').$row['code'];
        $matches[$key] ??= $row;
    }

    /** @return array<string,mixed> */
    protected function row(int $id, string $name, string $code, bool $variant): array
    {
        return ['label'=>$code.' | '.$name,'value'=>$code.'|'.$name,
            'code'=>$code,'name'=>$name,'product_id'=>$id,'variant'=>$variant];
    }
    protected function usesOptimizedIndexes(): bool { return false; }

    abstract protected function collectWordPrefix(array &$matches, string $term, int $limit): void;

    /** Exclude previously selected identities BEFORE SQL LIMIT, not afterwards. */
    protected function excludeSelectedProducts($query, array $matches, string $alias): void
    {
        $ids = [];
        foreach ($matches as $row) if (!$row['variant']) $ids[] = $row['product_id'];
        if ($ids) $query->whereNotIn($alias.'.id', $ids);
    }

    protected function excludeSelectedVariants($query, array $matches, string $alias): void
    {
        foreach ($matches as $row) {
            if (!$row['variant']) continue;
            $query->where(function ($q) use ($row, $alias) {
                $q->where($alias.'.product_id', '<>', $row['product_id'])
                    ->orWhere($alias.'.item_code', '<>', $row['code']);
            });
        }
    }
}

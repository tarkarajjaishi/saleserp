<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Bounded catalogue discovery; legacy line resolution remains with each workflow.
 * Does not require triggers, FULLTEXT, new tables, or special database privileges.
 */
class WorkflowProductDiscoveryService
{
    public function search(string $workflow, int $warehouseId, string $rawTerm, int $limit = 24): array
    {
        $term = trim($rawTerm);
        if ($term === '' || mb_strlen($term) > 120 || $warehouseId < 1 || !in_array($workflow, ['quotation', 'transfer'], true)) {
            return [];
        }
        $limit = max(1, min(30, $limit));
        $allowZero = $workflow === 'quotation' || config('without_stock') === 'yes';
        $matches = [];
        $escape = static fn (string $value): string => str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
        $eligible = static function ($query) use ($warehouseId, $allowZero) {
            $query->where(function ($q) use ($warehouseId, $allowZero) {
                $q->where('products.type', '<>', 'standard')
                    ->orWhereExists(function ($stock) use ($warehouseId, $allowZero) {
                        $stock->selectRaw('1')->from('product_warehouse')
                            ->whereColumn('product_warehouse.product_id', 'products.id')
                            ->where('product_warehouse.warehouse_id', $warehouseId);
                        if (!$allowZero) $stock->where('product_warehouse.qty', '>', 0);
                    });
            });
        };
        $push = static function ($p, $code, $isVariant = false, $serialFilter = null, $embeddedScan = false) use (&$matches, $limit, $warehouseId): void {
            $id = (int) $p->id;
            $serials = [null];
            if (!$isVariant && !empty($p->is_imei)) {
                $serials = [];
                foreach (DB::table('product_warehouse')->useWritePdo()
                    ->where('product_id', $id)->where('warehouse_id', $warehouseId)
                    ->where('qty', '>', 0)->whereNotNull('imei_number')
                    ->limit(30)->pluck('imei_number') as $csv) {
                    foreach (explode(',', (string) $csv) as $serial) {
                        $serial = trim($serial);
                        if ($serial !== '' && ($serialFilter === null || mb_stripos($serial, $serialFilter) !== false)) $serials[] = $serial;
                    }
                }
                $serials = array_values(array_unique($serials));
                if (!$serials && $serialFilter === null) $serials = [null];
            }
            foreach ($serials as $serial) {
                $key = $id . ':' . $code . ':' . $serial;
                if (isset($matches[$key]) || count($matches) >= $limit) return;
                $matches[$key] = [
                    'product_id' => $id, 'code' => (string) $code, 'name' => (string) $p->name,
                    'label' => (string) $code . ' | ' . (string) $p->name . ($serial ? ' | ' . $serial : ''),
                    'value' => (string) $code, 'variant' => (bool) $isVariant,
                    'imei' => $serial,
                    'embedded_scan' => (bool) $embeddedScan,
                ];
            }
        };
        // Exact identifiers precede code prefix, name prefix and literal substring matches.
        $variantCodes = DB::table('product_variants')->useWritePdo()
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.is_active', 1)->where('products.is_variant', 1)
            ->where('product_variants.item_code', $term);
        $eligible($variantCodes);
        $variantCodes->whereExists(function ($stock) use ($warehouseId, $allowZero) {
            $stock->selectRaw('1')->from('product_warehouse')
                ->whereColumn('product_warehouse.product_id', 'product_variants.product_id')
                ->whereColumn('product_warehouse.variant_id', 'product_variants.variant_id')
                ->where('product_warehouse.warehouse_id', $warehouseId);
            if (!$allowZero) $stock->where('product_warehouse.qty', '>', 0);
        });
        foreach ($variantCodes->orderBy('product_variants.item_code')->limit($limit)
            ->get(['products.id', 'products.name', 'product_variants.item_code']) as $match) {
            $push($match, $match->item_code, true);
        }
        // Scale-generated EAN-13 values encode a seven-digit product code plus
        // five quantity digits. Preserve the full scan for legacy line parsing.
        if (preg_match('/^\d{13}$/', $term) && count($matches) < $limit) {
            $embedded = Product::query()->useWritePdo()
                ->where('products.is_active', 1)
                ->where('products.is_embeded', 1)
                ->where('products.code', substr($term, 0, 7));
            $eligible($embedded);
            foreach ($embedded->orderBy('products.id')->limit($limit - count($matches))
                ->get(['products.id', 'products.code', 'products.name', 'products.is_variant', 'products.is_imei', 'products.type']) as $p) {
                $push($p, $term, false, null, true);
            }
        }
        if (mb_strlen($term) >= 6 && count($matches) < $limit) {
            $imeiQ = DB::table('product_warehouse')->useWritePdo()
                ->join('products', 'products.id', '=', 'product_warehouse.product_id')
                ->where('products.is_active', 1)->where('products.is_imei', 1)
                ->where('product_warehouse.warehouse_id', $warehouseId)
                ->whereNotNull('product_warehouse.imei_number');
            if (!$allowZero) $imeiQ->where('product_warehouse.qty', '>', 0);
            foreach ($imeiQ->whereRaw("product_warehouse.imei_number LIKE ? ESCAPE '!'", ['%' . $escape($term) . '%'])
                ->limit($limit)->get(['products.id','products.name','products.code','products.is_imei']) as $hit) {
                $push($hit, $hit->code, false, $term);
            }
        }
        $queries = [
            ['code', $term],
            ['code-prefix', $escape($term) . '%'],
            ['name-prefix', $escape($term) . '%'],
            ['name-substring', '%' . $escape($term) . '%'],
        ];
        foreach ($queries as [$mode, $pattern]) {
            if (count($matches) >= $limit) break;
            if (mb_strlen($term) === 1 && $mode !== 'code') break;
            $q = Product::query()->useWritePdo()->where('products.is_active', 1);
            $eligible($q);
            if ($mode === 'code') $q->where('products.code', $pattern);
            elseif ($mode === 'code-prefix') $q->whereRaw("products.code LIKE ? ESCAPE '!'", [$pattern]);
            else $q->whereRaw("products.name LIKE ? ESCAPE '!'", [$pattern]);
            foreach ($q->orderBy('products.id')->limit($limit - count($matches))->get(['products.id', 'products.code', 'products.name', 'products.is_variant', 'products.is_imei', 'products.type']) as $p) {
                if ($p->is_variant) {
                    foreach (DB::table('product_variants')->useWritePdo()->where('product_id', $p->id)
                        ->whereExists(function ($stock) use ($warehouseId, $allowZero) {
                            $stock->selectRaw('1')->from('product_warehouse')
                                ->whereColumn('product_warehouse.product_id', 'product_variants.product_id')
                                ->whereColumn('product_warehouse.variant_id', 'product_variants.variant_id')
                                ->where('product_warehouse.warehouse_id', $warehouseId);
                            if (!$allowZero) $stock->where('product_warehouse.qty', '>', 0);
                        })
                        ->orderBy('item_code')->limit($limit - count($matches))->pluck('item_code') as $code) {
                        $push($p, $code, true);
                    }
                } else {
                    $push($p, $p->code);
                }
            }
        }
        // Variant item codes also search directly, even when the parent code differs.
        if (count($matches) < $limit) {
            $variantQ = DB::table('product_variants')->useWritePdo()
                ->join('products', 'products.id', '=', 'product_variants.product_id')
                ->where('products.is_active', 1)->where('products.is_variant', 1);
            $eligible($variantQ);
            $variantQ->whereExists(function ($stock) use ($warehouseId, $allowZero) {
                $stock->selectRaw('1')->from('product_warehouse')
                    ->whereColumn('product_warehouse.product_id', 'product_variants.product_id')
                    ->whereColumn('product_warehouse.variant_id', 'product_variants.variant_id')
                    ->where('product_warehouse.warehouse_id', $warehouseId);
                if (!$allowZero) $stock->where('product_warehouse.qty', '>', 0);
            });
            $variantQ->where(function ($q) use ($term, $escape) {
                $q->where('product_variants.item_code', $term)
                    ->orWhereRaw("product_variants.item_code LIKE ? ESCAPE '!'", [$escape($term) . '%'])
                    ->orWhereRaw("product_variants.item_code LIKE ? ESCAPE '!'", ['%' . $escape($term) . '%']);
            });
            foreach ($variantQ->orderBy('product_variants.item_code')->limit($limit - count($matches))
                ->get(['products.id','products.name','product_variants.item_code']) as $p) {
                $push($p, $p->item_code, true);
            }
        }
        return array_values($matches);
    }
}

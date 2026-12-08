<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Optional trigger-maintained engine; retains the verified generation protocol and planner. */
class OptimizedProductSearchService extends PurchaseProductSearchBackend
{
    protected function usesOptimizedIndexes(): bool { return true; }

    /**
     * Never publish a result obtained while index contents were changing.
     * Both probes use the same primary DB with fresh, autocommit reads.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forPurchase(string $term, int $limit = 24): array
    {
        $readiness = app(ProductSearchIndexReadiness::class);
        $generation = $readiness->captureReadyGeneration();

        try {
            $results = parent::forPurchase($term, $limit);
        } catch (\Throwable $e) {
            // If DDL/backfill removed an index table mid-lookup, report the
            // overlap as temporary unavailability rather than a server error.
            $readiness->assertSameReadyGeneration($generation);
            throw $e;
        }

        // This must also cover exact-code hits and all early-return paths.
        $readiness->assertSameReadyGeneration($generation);
        return $results;
    }

    /**
     * Native database triggers maintain a distinct (two-codepoint gram,
     * product ID) index even for raw SQL/CSV changes. Use a sampled selective gram
     * as an indexed anchor. Full literal substring verification happens in
     * SQL BEFORE LIMIT, so no unrelated candidate can hide a matching item.
     *
     * A product can contain a gram many times; the unique index prevents
     * that product from consuming several result slots.
     * @param array<string,array<string,mixed>> $matches
     */
    protected function collectWordPrefix(array &$matches, string $term, int $limit): void
    {
        if (mb_strlen($term, 'UTF-8') < 2) return;

        $grams = [];
        $length = mb_strlen($term, 'UTF-8');
        for ($i = 0; $i + 1 < $length; $i++) {
            $grams[mb_substr($term, $i, 2, 'UTF-8')] = true;
        }
        if (!$grams) return;

        // Bound planning work, not search candidates. Counting entire common
        // postings lists can cost more than the search itself. Each derived
        // table reads at most 256 covering-index entries, in one round trip.
        $probes = [];
        $bindings = [];
        foreach (array_keys($grams) as $position => $gram) {
            $gram = (string) $gram; // PHP converts numeric array keys to ints.
            $probes[] = 'SELECT ? AS gram, COUNT(*) AS hit_count, '.$position.' AS position '
                .'FROM (SELECT product_id FROM product_name_search_bigrams FORCE INDEX (PRIMARY) '
                .'WHERE gram = ? LIMIT 256) AS probe_'.$position;
            $bindings[] = $gram;
            $bindings[] = $gram;
        }
        $ranked = collect(DB::select(implode(' UNION ALL ', $probes)
            .' ORDER BY hit_count, position LIMIT 1', $bindings, false));
        if ($ranked->isEmpty() || (int) $ranked[0]->hit_count === 0) return;

        $anchor = $ranked[0]->gram;
        // Use an explicit escape character, independent of MySQL's
        // NO_BACKSLASH_ESCAPES SQL mode. % and _ are literal product text.
        $literal = '%' . $this->escapeLike($term) . '%';

        foreach ([false, true] as $variant) {
            if (count($matches) >= $limit) return;
            $query = DB::table('product_name_search_bigrams as bg')->useWritePdo()
                ->fromRaw('`product_name_search_bigrams` AS `bg` FORCE INDEX (`PRIMARY`) STRAIGHT_JOIN `products` AS `p` ON `p`.`id` = `bg`.`product_id`')
                ->where('bg.gram', '=', $anchor)
                ->where('p.is_active', 1)->where('p.type', 'standard')
                ->whereRaw("p.name LIKE ? ESCAPE '!'", [$literal]);
            // Full substring verification already implies all other grams.
            // Redundant EXISTS probes can run before eligibility filtering and
            // turn a rejected variant catalogue into thousands of extra reads.
            if ($variant) {
                $query->where('p.is_variant', 1)->whereExists(function ($sub) use ($matches) {
                    $sub->selectRaw('1')->from('product_variants as pv')
                        ->whereColumn('pv.product_id', 'p.id');
                    $this->excludeSelectedVariants($sub, $matches, 'pv');
                });
            } else {
                $this->excludeSelectedProducts($query, $matches, 'p');
                $query->where(function ($sub) {
                    $sub->whereNull('p.is_variant')->orWhere('p.is_variant', 0);
                });
            }
            // The SELECT modifier also prevents EXISTS semijoin rewrites from
            // moving a full variant scan ahead of the ordered gram anchor.
            $parents = $query->selectRaw('STRAIGHT_JOIN p.id, p.name, p.code')
                ->orderBy('bg.product_id')->limit($limit - count($matches))->get();
            foreach ($parents as $p) {
                $this->appendProduct($matches, $p, $variant, $limit);
                if (count($matches) >= $limit) return;
            }
        }
    }

}

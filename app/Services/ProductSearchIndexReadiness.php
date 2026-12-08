<?php

namespace App\Services;

use App\Exceptions\ProductSearchIndexUnavailable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * An uncached, monotonic readiness generation is checked before AND after the
 * complete search. The marker must never participate in backfill table locks.
 *
 * Search endpoints must use the primary database in ordinary autocommit mode;
 * a transaction with a long-lived repeatable-read snapshot is not supported.
 */
class ProductSearchIndexReadiness
{
    private const TABLE = 'product_name_search_build_state';

    public function captureReadyGeneration(): int
    {
        $state = $this->readState();
        if (!$state || (int) $state->is_ready !== 1 || (int) $state->generation < 1) {
            throw new ProductSearchIndexUnavailable();
        }
        return (int) $state->generation;
    }

    /** A rebuild, rollback, or absent marker invalidates the ENTIRE lookup. */
    public function assertSameReadyGeneration(int $expected): void
    {
        $state = $this->readState();
        if (!$state || (int) $state->is_ready !== 1 || (int) $state->generation !== $expected) {
            throw new ProductSearchIndexUnavailable();
        }
    }

    private function readState(): ?object
    {
        $connection = DB::connection();
        // A snapshot from any enclosing transaction cannot certify freshness.
        if ($connection->transactionLevel() > 0 || $connection->getPdo()->inTransaction()
            || !(bool) $connection->getPdo()->getAttribute(\PDO::ATTR_AUTOCOMMIT)) {
            throw new ProductSearchIndexUnavailable();
        }
        try {
            return $connection->table(self::TABLE)->useWritePdo()->where('id', 1)
                ->first(['is_ready', 'generation']);
        } catch (QueryException $e) {
            // A partial first installation may not yet have created the state
            // table or generation column. Never interpret that as no products.
            if (in_array((int) ($e->errorInfo[1] ?? 0), [1054, 1146], true)) {
                throw new ProductSearchIndexUnavailable();
            }
            throw $e;
        }
    }
}

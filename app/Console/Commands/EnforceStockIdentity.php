<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EnforceStockIdentity extends Command
{
    protected $signature = 'stock:enforce-identity {--apply : Apply the constraint after approved normalization and stopping writers}';
    protected $description = 'Check stock identity duplicates; optionally enforce uniqueness after separately approved normalization';

    public function handle(): int
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            $this->error('This staged constraint supports MySQL/MariaDB only.');
            return self::FAILURE;
        }
        // Zero is reserved for NULL in the generated identity keys. Refuse
        // malformed legacy dimensions instead of collapsing distinct tuples.
        if (DB::table('product_warehouse')->where(function ($query) {
            $query->where('variant_id', '<=', 0)->orWhere('product_batch_id', '<=', 0);
        })->exists()) {
            $this->error('Non-positive variant or batch IDs require separate review. No schema changes applied.');
            return self::FAILURE;
        }
        $groups = DB::table('product_warehouse')->selectRaw('product_id, warehouse_id, COALESCE(variant_id,0) AS variant_key, COALESCE(product_batch_id,0) AS batch_key')
            ->groupByRaw('product_id, warehouse_id, COALESCE(variant_id,0), COALESCE(product_batch_id,0)')
            ->havingRaw('COUNT(*) > 1');
        $count = DB::query()->fromSub($groups, 'duplicate_identities')->count();
        $this->line('Duplicate stock identities: '.$count);
        if ($count > 0) {
            $this->error('No schema changes applied. Historical normalization requires a separately approved repair plan.');
            return self::FAILURE;
        }
        if (!$this->option('apply')) {
            $this->info('Check only. Stop all writers and approve normalization/backup before using --apply.');
            return self::SUCCESS;
        }
        // Additive and restartable: MySQL DDL commits independently of data transactions.
        foreach (['stock_variant_key' => 'variant_id', 'stock_batch_key' => 'product_batch_id'] as $key => $source) {
            if (Schema::hasColumn('product_warehouse', $key)) {
                $column = DB::selectOne('SELECT GENERATION_EXPRESSION AS expression FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['product_warehouse', $key]);
                $expression = strtolower(preg_replace('/[\s`]/', '', (string) ($column->expression ?? '')));
                if ($expression !== "coalesce({$source},0)") {
                    $this->error('Existing stock key column has an unexpected definition; manual schema review is required.');
                    return self::FAILURE;
                }
            } else {
                DB::statement("ALTER TABLE product_warehouse ADD COLUMN {$key} BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE({$source}, 0)) STORED");
            }
        }
        $exists = DB::select("SHOW INDEX FROM product_warehouse WHERE Key_name = 'product_warehouse_identity_unique'");
        if (!$exists) {
            DB::statement('ALTER TABLE product_warehouse ADD UNIQUE INDEX product_warehouse_identity_unique (product_id, warehouse_id, stock_variant_key, stock_batch_key)');
        } else {
            $columns = collect($exists)->sortBy('Seq_in_index')->pluck('Column_name')->all();
            if ($columns !== ['product_id', 'warehouse_id', 'stock_variant_key', 'stock_batch_key'] || collect($exists)->contains(fn ($index) => (int) $index->Non_unique !== 0)) {
                $this->error('Existing stock index has an unexpected definition; manual schema review is required.');
                return self::FAILURE;
            }
        }
        $this->info('Stock identity constraint is present. No customer rows were normalized by this command.');
        return self::SUCCESS;
    }
}

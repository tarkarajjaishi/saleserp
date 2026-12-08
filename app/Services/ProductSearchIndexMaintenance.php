<?php

namespace App\Services;

use RuntimeException;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Search-only, database-maintained substring index. It is intentionally not a
 * source of stock, cost, accounting, or product-selection authority.
 *
 * Optional maintenance holds a database write lock for the full backfill.
 * Run in a supervised maintenance window with CREATE TRIGGER and LOCK TABLES
 * privileges. Never disable binary logging or silently change server globals.
 */
class ProductSearchIndexMaintenance
{
    private const TABLE = 'product_name_search_bigrams';

    private const STATE = 'product_name_search_build_state';

    private const TRIGGERS = [
        'trg_salepro_search_grams_ai',
        'trg_salepro_search_grams_au',
        'trg_salepro_search_grams_ad',
    ];

    private ?\Illuminate\Database\Connection $maintenanceConnection = null;

    public function rebuild(): void
    {
        $this->withMaintenanceLock(fn () => $this->buildIndex());
    }

    private function buildIndex(): void
    {
        $column = $this->db()->selectOne(
            "SELECT CHARACTER_SET_NAME AS charset_name, COLLATION_NAME AS collation_name
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'name'"
        );
        if (!$column || !preg_match('/^[a-z0-9_]+$/iD', (string) $column->charset_name)
            || !preg_match('/^[a-z0-9_]+$/iD', (string) $column->collation_name)) {
            throw new RuntimeException('Unable to resolve products.name character set and collation for product search.');
        }

        // Create the readiness marker BEFORE touching triggers or gram rows.
        // MySQL DDL is not transactional: an interrupted migration must never
        // leave a partial index exposed as an apparently complete catalogue.
        if (!$this->db()->getSchemaBuilder()->hasTable(self::STATE)) {
            $this->db()->getSchemaBuilder()->create(self::STATE, function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->boolean('is_ready')->default(false);
                $table->unsignedBigInteger('generation')->default(0);
                $table->timestamp('updated_at')->nullable();
            });
        }
        // Recovery from an interrupted first installation may find the old
        // marker layout. Upgrade it BEFORE starting the long backfill.
        if (!$this->db()->getSchemaBuilder()->hasColumn(self::STATE, 'generation')) {
            $this->db()->getSchemaBuilder()->table(self::STATE, function (Blueprint $table) {
                $table->unsignedBigInteger('generation')->default(0);
            });
        }
        $this->db()->table(self::STATE)->insertOrIgnore([
            // A lost marker starts a fresh epoch, not the previous initial token.
            'id' => 1, 'is_ready' => false, 'generation' => random_int(1, PHP_INT_MAX >> 2), 'updated_at' => now(),
        ]);
        // This UPDATE MUST commit before touching indexed rows or taking
        // product/index locks. Every rebuild advances a durable generation.
        $this->db()->table(self::STATE)->where('id', 1)->update([
            'is_ready' => false,
            'generation' => $this->db()->raw('`generation` + 1'),
            'updated_at' => now(),
        ]);

        // The derived gram collation must match products.name: a different
        // accent/case equivalence could silently omit otherwise matching names.
        if (!$this->db()->getSchemaBuilder()->hasTable(self::TABLE)) {
            $this->db()->getSchemaBuilder()->create(self::TABLE, function (Blueprint $table) use ($column) {
                $table->unsignedInteger('product_id'); // products.id is UNSIGNED INT
                $table->string('gram', 2)
                    ->charset($column->charset_name)
                    ->collation($column->collation_name);
                // One row per distinct (gram, product). No result-limit loss
                // from repeated grams in the same product name.
                $table->primary(['gram', 'product_id'], 'pk_product_name_gram');
                $table->index('product_id', 'idx_product_name_gram_product');
            });
        }

        // Install database-side maintenance before backfill. Raw SQL updates,
        // CSV imports and integrations then use the same source of truth.
        foreach (self::TRIGGERS as $trigger) {
            if (!$this->triggerExists($trigger)) {
                $this->db()->unprepared($this->createTriggerSql($trigger));
            }
        }

        // Confirm all three named product triggers exist before certifying any
        // index data; interrupted or partially applied DDL is not enough.
        foreach (self::TRIGGERS as $trigger) {
            if (!$this->triggerExists($trigger)) {
                throw new RuntimeException('Product search index trigger missing: ' . $trigger);
            }
        }

        // LOCK TABLES is deliberately required rather than relying on Laravel
        // maintenance mode: direct SQL or another application could still write.
        // This also makes interrupted, partially applied migrations rerunnable.
        // Failure to obtain the lock must fail the migration, not create a
        // silently incomplete search index.
        $this->db()->statement('LOCK TABLES `products` READ, `' . self::TABLE . '` WRITE');
        try {
            $this->db()->table(self::TABLE)->delete();
            $this->db()->table('products')->select(['id', 'name'])->orderBy('id')
                ->chunkById(100, function ($products) {
                    $rows = [];
                    foreach ($products as $product) {
                        $name = (string) ($product->name ?? '');
                        // PHP and MySQL SUBSTRING are both counting Unicode
                        // codepoints in the connection's utf8mb4 charset.
                        $grams = [];
                        $length = mb_strlen($name, 'UTF-8');
                        for ($i = 0; $i + 1 < $length; $i++) {
                            $grams[mb_substr($name, $i, 2, 'UTF-8')] = true;
                        }
                        foreach (array_keys($grams) as $gram) {
                            $rows[] = ['product_id' => $product->id, 'gram' => $gram];
                        }
                    }
                    foreach (array_chunk($rows, 500) as $part) {
                        $this->db()->table(self::TABLE)->insertOrIgnore($part);
                    }
                });

            // A fast safety invariant in addition to the successful chunk
            // traversal: every name containing >=2 codepoints must have an
            // index entry. Missing entries indicate an incomplete build.
            $missing = $this->db()->selectOne(
                'SELECT EXISTS(SELECT 1 FROM `products`'
                . " WHERE CHAR_LENGTH(COALESCE(`name`, '')) >= 2"
                . ' AND NOT EXISTS (SELECT 1 FROM `product_name_search_bigrams`'
                . ' WHERE `product_id` = `products`.`id`)) AS missing'
            );
            if ((int) ($missing->missing ?? 1) !== 0) {
                throw new RuntimeException('Product search index failed completeness verification; it remains unavailable.');
            }

        } finally {
            $this->db()->statement('UNLOCK TABLES');
        }

        // Publish readiness only AFTER the complete locked build and unlock.
        // Meanwhile the separate marker is freely readable as not-ready.
        // Active triggers protect subsequent edits after unlocking products.
        $this->db()->table(self::STATE)->where('id', 1)->update([
            'is_ready' => true,
            'generation' => $this->db()->raw('`generation` + 1'),
            'updated_at' => now(),
        ]);
    }

    public function remove(): void
    {
        $this->withMaintenanceLock(fn () => $this->removeIndex());
    }

    private function removeIndex(): void
    {
        if ($this->db()->getSchemaBuilder()->hasTable(self::STATE)) {
            if (!$this->db()->getSchemaBuilder()->hasColumn(self::STATE, 'generation')) {
                $this->db()->getSchemaBuilder()->table(self::STATE, function (Blueprint $table) {
                    $table->unsignedBigInteger('generation')->default(0);
                });
            }
            $this->db()->table(self::STATE)->where('id', 1)->update([
                'is_ready' => false,
                'generation' => $this->db()->raw('`generation` + 1'),
                'updated_at' => now(),
            ]);
        }
        foreach (self::TRIGGERS as $trigger) {
            $this->db()->unprepared('DROP TRIGGER IF EXISTS `' . $trigger . '`');
        }
        $this->db()->getSchemaBuilder()->dropIfExists(self::TABLE);
        // Keep the tiny unavailable marker across rollback. Retaining the
        // monotonic generation prevents a ready->build->ready ABA race when
        // a migration is rolled back and re-installed during a lookup.
    }

    private function db(): \Illuminate\Database\Connection
    {
        return $this->maintenanceConnection;
    }

    /** Serialize rebuild/rollback through publication, on one non-reconnecting writer. */
    private function withMaintenanceLock(callable $operation): void
    {
        $this->assertApprovedMaintenance();
        $config = DB::connection()->getConfig();
        $config = array_merge($config, $config['write'] ?? []);
        unset($config['read'], $config['write']);
        // The factory connection has no automatic Laravel reconnector. Losing
        // this session also loses table/advisory locks: abort, never resume DML.
        $connection = app('db.factory')->make($config);
        $connection->setEventDispatcher(app('events'));
        $this->maintenanceConnection = $connection;
        $lock = 'salepro-search:' . hash('sha1', $connection->getDatabaseName());
        $acquired = false;
        try {
            $pdo = $connection->getPdo();
            if ($pdo->inTransaction() || !(bool) $pdo->getAttribute(\PDO::ATTR_AUTOCOMMIT)) {
                throw new RuntimeException('Product search maintenance requires autocommit.');
            }
            $acquired = (int) $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock], false)->acquired === 1;
            if (!$acquired) {
                throw new RuntimeException('Product search index maintenance is already running.');
            }
            $operation();
        } finally {
            if ($acquired) {
                try { $connection->selectOne('SELECT RELEASE_LOCK(?)', [$lock], false); }
                catch (\Throwable $ignored) { /* A lost session already released its locks. */ }
            }
            $connection->disconnect();
            $this->maintenanceConnection = null;
        }
    }

    private function assertApprovedMaintenance(): void
    {
        // The browser /migrate endpoint cannot supervise a multi-minute,
        // write-blocking rebuild. Never begin DDL merely because migrate ran.
        if (!app()->runningInConsole() ||
            config('salepro_product_search.allow_supervised_backfill') !== true) {
            throw new RuntimeException(
                'Product search index requires a supervised CLI maintenance during an approved maintenance window. '
                . 'Back up the database, verify CREATE TRIGGER and LOCK TABLES privileges, '
                . 'run product-search:index --supervised (or --remove) from the CLI. '
                . 'Browser /migrate never runs this optional backfill.'
            );
        }
    }

    private function triggerExists(string $name): bool
    {
        return $this->db()->table('information_schema.TRIGGERS')
            ->whereRaw('TRIGGER_SCHEMA = DATABASE()')
            ->where('TRIGGER_NAME', $name)
            ->exists();
    }

    private function createTriggerSql(string $name): string
    {
        if ($name === self::TRIGGERS[2]) {
            return "CREATE TRIGGER `{$name}` AFTER DELETE ON `products` FOR EACH ROW
                    DELETE FROM `product_name_search_bigrams` WHERE `product_id` = OLD.id";
        }

        $event = $name === self::TRIGGERS[0] ? 'INSERT' : 'UPDATE';
        $refreshCondition = $event === 'UPDATE'
            ? "IF NOT (BINARY COALESCE(OLD.name, '') = BINARY COALESCE(NEW.name, '')) THEN"
            : '';
        $refreshEnd = $event === 'UPDATE' ? 'END IF;' : '';
        $delete = $event === 'UPDATE'
            ? 'DELETE FROM `product_name_search_bigrams` WHERE `product_id` = NEW.id;'
            : '';

        return "CREATE TRIGGER `{$name}` AFTER {$event} ON `products` FOR EACH ROW
            BEGIN
                DECLARE search_name VARCHAR(255) CHARACTER SET utf8mb4;
                DECLARE gram_position INTEGER DEFAULT 1;
                {$refreshCondition}
                    {$delete}
                    SET search_name = COALESCE(NEW.name, '');
                    WHILE gram_position < CHAR_LENGTH(search_name) DO
                        INSERT IGNORE INTO `product_name_search_bigrams` (`gram`, `product_id`)
                        VALUES (SUBSTRING(search_name, gram_position, 2), NEW.id);
                        SET gram_position = gram_position + 1;
                    END WHILE;
                {$refreshEnd}
            END";
    }
}

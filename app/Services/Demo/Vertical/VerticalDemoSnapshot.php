<?php

namespace App\Services\Demo\Vertical;

use App\Console\Commands\ResetDB;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Data-only SQL snapshot of a built vertical demo, written without the mysql
 * client binaries. The file uses explicit-column INSERTs, the format the
 * existing reset:db reader (ResetDB::readDump) expects, so restore reuses
 * ResetDB's validation and truncate-and-load logic.
 */
final class VerticalDemoSnapshot
{
    /** Runtime tables whose rows must not travel with a demo snapshot. */
    private const SKIP = ['cache', 'cache_locks', 'sessions', 'jobs', 'failed_jobs', 'job_batches', 'migrations'];

    /**
     * Tables a restore never touches. The migrations list describes this
     * install's schema, not the demo data: replacing it with the list from an
     * older snapshot would make the next `migrate` re-run newer migrations.
     */
    private const KEEP_ON_RESTORE = ['migrations'];

    public function dump(string $path, string $vertical, string $builtAsOf): array
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        $tmp = $path.'.part';
        $out = fopen($tmp, 'wb');
        if (!$out) {
            throw new RuntimeException("Cannot write snapshot {$tmp}");
        }
        fwrite($out, "-- SalePro vertical demo snapshot: {$vertical}\n-- History as of {$builtAsOf}; generated ".now()->toIso8601String()."\n-- Data only (INSERT statements). Restore with: php artisan salepro:demo-vertical {$vertical} --restore\n\n");

        // Read TIMESTAMP values in UTC: the reset:db loader inserts with
        // time_zone '+00:00', so both sides must agree or times shift.
        $zone = $pdo->query('SELECT @@SESSION.time_zone')->fetchColumn();
        $pdo->exec("SET SESSION time_zone = '+00:00'");
        try {
            [$tables, $rows] = $this->writeTables($pdo, $out);
        } finally {
            $pdo->exec('SET SESSION time_zone = '.$pdo->quote((string) $zone));
        }
        fclose($out);
        rename($tmp, $path);

        return ['path' => $path, 'tables' => $tables, 'rows' => $rows, 'bytes' => filesize($path)];
    }

    /** @return array{0:int,1:int} tables and rows written */
    private function writeTables(PDO $pdo, $out): array
    {
        $tables = 0;
        $rows = 0;
        foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$table]) {
            if (in_array($table, self::SKIP, true)) {
                continue;
            }
            // Generated columns cannot be inserted; MySQL recomputes them.
            $columns = [];
            foreach ($pdo->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $column) {
                if (stripos((string) $column['Extra'], 'GENERATED') === false) {
                    $columns[] = $column['Field'];
                }
            }
            $columnSql = implode(', ', array_map(fn ($c) => '`'.$c.'`', $columns));
            $selectSql = implode(', ', array_map(fn ($c) => '`'.$c.'`', $columns));
            $order = in_array('id', $columns, true) ? ' ORDER BY `id`' : '';
            $offset = 0;
            $chunk = 500;
            $tableRows = 0;
            do {
                $batch = $pdo->query('SELECT '.$selectSql.' FROM `'.$table.'`'.$order.' LIMIT '.$chunk.' OFFSET '.$offset)->fetchAll(PDO::FETCH_ASSOC);
                if ($batch) {
                    $values = [];
                    foreach ($batch as $row) {
                        $values[] = '('.implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row))).')';
                    }
                    fwrite($out, 'INSERT INTO `'.$table.'` ('.$columnSql.') VALUES '.implode(",\n", $values).";\n");
                    $tableRows += count($batch);
                }
                $offset += $chunk;
            } while (count($batch) === $chunk);
            $tables++;
            $rows += $tableRows;
        }

        return [$tables, $rows];
    }

    /**
     * Truncate every table and load the snapshot (via ResetDB's loader).
     */
    public function restore(string $path, ?Connection $connection = null): array
    {
        $connection ??= DB::connection();
        $reset = app(ResetDB::class);
        $dump = $reset->readDump($path);
        // Snapshots written before migrations were skipped still carry its rows.
        $dump['inserts'] = array_values(array_filter(
            $dump['inserts'],
            fn (string $sql) => !preg_match('/^\s*INSERT INTO `('.implode('|', array_map('preg_quote', self::KEEP_ON_RESTORE)).')`/i', $sql)
        ));
        $dump['tables'] = array_values(array_diff($dump['tables'], self::KEEP_ON_RESTORE));
        $tables = array_values(array_diff($reset->validate($connection, $dump), self::KEEP_ON_RESTORE));
        $reset->restore($connection, $dump, $tables);

        return ['tables' => count($dump['tables']), 'statements' => count($dump['inserts'])];
    }
}

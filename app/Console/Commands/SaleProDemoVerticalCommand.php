<?php

namespace App\Console\Commands;

use App\Services\Demo\Vertical\VerticalDemoBuilder;
use App\Services\Demo\Vertical\VerticalDemoDefinitions;
use App\Services\Demo\Vertical\VerticalDemoSafety;
use App\Services\Demo\Vertical\VerticalDemoSnapshot;
use App\Services\Demo\Vertical\VerticalDemoValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

class SaleProDemoVerticalCommand extends Command
{
    protected $signature = 'salepro:demo-vertical
        {vertical : allinone|pharmacy|restaurant|electronics|repair|supermarket}
        {--database= : Target database (must equal the allowed demo database for the vertical)}
        {--snapshot : After building, write storage/app/demo-snapshots/{vertical}.sql}
        {--restore : Restore the database from its snapshot instead of building}
        {--dump : Write the snapshot of the existing demo database without rebuilding}
        {--scale=full : full or small (a fast subset, for tests and smoke checks)}
        {--as-of= : Build history as of this date (default today; history ends yesterday)}
        {--no-validate : Skip the post-build validation}';

    protected $description = 'Build (or restore) a vertical demo database: pharmacy, restaurant, electronics, repair, supermarket or all-in-one';

    public function handle(VerticalDemoBuilder $builder, VerticalDemoSnapshot $snapshot, VerticalDemoValidator $validator): int
    {
        try {
            $vertical = VerticalDemoDefinitions::assertKnown((string) $this->argument('vertical'));
            $database = (string) ($this->option('database') ?: VerticalDemoDefinitions::allowedDatabase($vertical));
            VerticalDemoSafety::assertCanTarget($vertical, $database);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('dump')) {
            try {
                $this->useDatabase($database);
                $asOf = (string) (DB::table('sales')->max('created_at') ?? now());
                $dump = $snapshot->dump(VerticalDemoDefinitions::snapshotPath($vertical), $vertical, substr($asOf, 0, 10));
                $this->info(sprintf('Snapshot: %s (%d tables, %d rows, %.1f MB)', $dump['path'], $dump['tables'], $dump['rows'], $dump['bytes'] / 1048576));

                return self::SUCCESS;
            } catch (Throwable $e) {
                $this->error('SNAPSHOT FAILED: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        return $this->option('restore')
            ? $this->restore($vertical, $database, $snapshot)
            : $this->build($vertical, $database, $builder, $snapshot, $validator);
    }

    private function build(string $vertical, string $database, VerticalDemoBuilder $builder, VerticalDemoSnapshot $snapshot, VerticalDemoValidator $validator): int
    {
        $started = microtime(true);
        // Build with a process-local cache: settings are cached per install,
        // not per database, so parallel builds must not share the file cache.
        $installCacheStore = (string) config('cache.default');
        config(['cache.default' => 'array']);
        try {
            $definition = VerticalDemoDefinitions::load($vertical, (string) $this->option('scale'));
            $this->createDatabaseIfMissing($database);
            $this->useDatabase($database);

            $this->info("Building '{$vertical}' into '{$database}' (fresh migrate and seed)...");
            if (Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true]) !== 0) {
                throw new RuntimeException('migrate:fresh --seed failed: '.Artisan::output());
            }
            if (array_key_exists('localization:initialize', Artisan::all())) {
                Artisan::call('localization:initialize');
            }
            $builder->clearCaches();

            $result = $builder->onLog(fn (string $line) => $this->line('  '.$line))
                ->build($definition, ['as_of' => $this->option('as-of') ?: null]);
            $result['seconds_total'] = round(microtime(true) - $started, 1);
            $this->info('Built in '.$result['seconds_total'].'s');
            $this->line(json_encode($result['counters']));
            foreach (array_slice($result['notes'], 0, 15) as $note) {
                $this->line('  note: '.$note);
            }

            $passed = true;
            if (!$this->option('no-validate')) {
                $report = $validator->validate($definition);
                $this->line(json_encode($report, JSON_PRETTY_PRINT));
                $passed = $report['passed'];
            }

            if ($this->option('snapshot')) {
                $dump = $snapshot->dump(VerticalDemoDefinitions::snapshotPath($vertical), $vertical, $result['as_of']);
                $this->info(sprintf('Snapshot: %s (%d tables, %d rows, %.1f MB)', $dump['path'], $dump['tables'], $dump['rows'], $dump['bytes'] / 1048576));
            }

            $this->forgetInstallCache($installCacheStore);

            return $passed ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->error('VERTICAL DEMO BUILD FAILED: '.$e->getMessage());
            $this->line($e->getFile().':'.$e->getLine());

            return self::FAILURE;
        }
    }

    private function restore(string $vertical, string $database, VerticalDemoSnapshot $snapshot): int
    {
        $path = VerticalDemoDefinitions::snapshotPath($vertical);
        if (!is_file($path)) {
            $this->error("No snapshot at {$path}. Build with --snapshot first.");

            return self::FAILURE;
        }
        $lock = fopen(storage_path("framework/demo-vertical-{$vertical}.lock"), 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            $this->warn('Another restore is running. Skipping.');

            return self::SUCCESS;
        }
        $started = microtime(true);
        // When the demo database is this install's own database (a hosted
        // demo), take the site offline while tables are truncated and reloaded.
        $live = strtolower($database) === strtolower((string) config('database.connections.'.config('database.default').'.database'));
        $wentDown = false;
        try {
            if ($live && !$this->laravel->maintenanceMode()->active()) {
                $this->call('down', ['--retry' => 30]);
                $wentDown = true;
            }
            $this->useDatabase($database);
            $result = $snapshot->restore($path);
            app(VerticalDemoBuilder::class)->clearCaches();
            if ($wentDown) {
                $this->call('up');
                $wentDown = false;
            }
            $this->info(sprintf('Restored %s from %s in %.1fs (%d statements).', $database, $path, microtime(true) - $started, $result['statements']));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('RESTORE FAILED: '.$e->getMessage());
            if ($wentDown) {
                $this->error('The site stays in maintenance mode because the restore did not complete. Fix and rerun, or run php artisan up.');
            }

            return self::FAILURE;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Drop the install's cached settings and lists after a rebuild. */
    private function forgetInstallCache(string $store): void
    {
        try {
            $cache = \Illuminate\Support\Facades\Cache::store($store);
            foreach (['biller_list', 'brand_list', 'category_list', 'categories_list', 'coupon_list', 'customer_list',
                'customer_group_list', 'product_list', 'product_list_with_variant', 'warehouse_list', 'unit_list',
                'table_list', 'tax_list', 'currency', 'general_setting', 'pos_setting', 'user_role', 'permissions',
                'role_has_permissions', 'role_has_permissions_list', 'alert_product_count'] as $key) {
                $cache->forget($key);
            }
        } catch (Throwable $e) {
            $this->warn('Could not clear the install cache: '.$e->getMessage());
        }
    }

    private function createDatabaseIfMissing(string $database): void
    {
        $name = config('database.default');
        $config = config("database.connections.{$name}");
        if (($config['driver'] ?? null) !== 'mysql') {
            throw new RuntimeException('Vertical demos require a MySQL connection.');
        }
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s', $config['host'], $config['port'] ?? 3306),
            $config['username'],
            $config['password']
        );
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }

    private function useDatabase(string $database): void
    {
        $name = config('database.default');
        config(["database.connections.{$name}.database" => $database]);
        DB::purge($name);
        DB::reconnect($name);
        if (DB::connection()->getDatabaseName() !== $database) {
            throw new RuntimeException("Could not switch to {$database}.");
        }
    }
}

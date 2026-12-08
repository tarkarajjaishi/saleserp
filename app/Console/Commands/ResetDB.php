<?php

namespace App\Console\Commands;

use Illuminate\Database\Connection;
use PDO;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ResetDB extends Command
{
    use \App\Traits\CacheForget;

    protected $signature = 'reset:db {--check : Validate without resetting data}';
    protected $description = 'Restore demo data while keeping the existing database schema';

    public function handle(): int
    {
        $lock = null;
        $wasDown = false;
        $resetStarted = false;
        try {
            $connection = DB::connection();
            $dump = $this->readDump(base_path('salepropos.sql'));
            $tables = $this->validate($connection, $dump);
            if ($this->option('check')) {
                $this->info('SQL data and schema check passed. No data changed.');
                return self::SUCCESS;
            }
            $lock = fopen(storage_path('framework/demo-reset.lock'), 'c');
            if (!$lock) {
                throw new RuntimeException('Could not open reset lock.');
            }
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                $this->warn('Another reset is running. Skipping.');
                return self::SUCCESS;
            }
            if ($this->laravel->maintenanceMode()->active()) {
                throw new RuntimeException('Application is already in maintenance mode.');
            }
            if ($this->call('down', ['--retry' => 60]) !== self::SUCCESS) {
                throw new RuntimeException('Could not enable maintenance mode.');
            }
            $wasDown = true;
            sleep(2);
            $roles = $connection->table('roles')->pluck('id')->all();
            $resetStarted = true;
            $this->restore($connection, $dump, $tables);
            $roles = array_unique(array_merge($roles, $connection->table('roles')->pluck('id')->all()));
            $this->clearDemoCache($roles);
            if ($this->call('up') !== self::SUCCESS) {
                throw new RuntimeException('Could not disable maintenance mode. Run php artisan up.');
            }
            $wasDown = false;
            Log::info('Demo data reset completed.');
            $this->info('Demo data reset completed. Table structure preserved.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::error('Demo data reset failed.', ['error' => $e->getMessage()]);
            $this->error($e->getMessage());
            if ($resetStarted) {
                $this->error('Demo remains in maintenance mode because the data reset did not complete.');
            }
            return self::FAILURE;
        } finally {
            // TRUNCATE cannot roll back. Keep incomplete imports offline.
            if ($wasDown && !$resetStarted && $this->call('up') !== self::SUCCESS) {
                $this->error('Could not disable maintenance mode. Run php artisan up.');
            }
            if (is_resource($lock)) {
                fclose($lock);
            }
        }
    }

    private function clearDemoCache(array $roles): void
    {
        foreach (['biller_list', 'brand_list', 'category_list', 'categories_list',
            'coupon_list', 'customer_list', 'customer_group_list', 'product_list',
            'product_list_with_variant', 'warehouse_list', 'unit_list', 'table_list',
            'tax_list', 'currency', 'general_setting', 'pos_setting', 'user_role',
            'permissions', 'role_has_permissions', 'role_has_permissions_list',
            'alert_product_count'] as $key) {
            $this->cacheForget($key);
        }
        foreach ($roles as $role) {
            app(\App\Services\PermissionService::class)->clearRolePermissionsCache($role);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Read INSERT-only SQL files, or the data INSERTs in a full export.
     */
    public function readDump(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('SQL file is missing or unreadable: '.$path);
        }
        $file = fopen($path, 'rb');
        if (!$file) {
            throw new RuntimeException('Could not open SQL file.');
        }
        $tables = $inserts = [];
        $buffer = '';
        $quote = null;
        $escaped = false;
        $customDelimiter = false;
        try {
            while (($line = fgets($file)) !== false) {
                if ($buffer === '') {
                    if (preg_match('/^DELIMITER\s+(\S+)/i', $line, $match)) {
                        $customDelimiter = $match[1] !== ';';
                        continue;
                    }
                    if ($customDelimiter) {
                        continue;
                    }
                    if (!preg_match('/^\s*INSERT INTO `([^`]+)`/i', $line, $match)) {
                        continue;
                    }
                    $tables[] = $match[1];
                    $line = ltrim($line);
                }
                for ($i = 0, $length = strlen($line); $i < $length; $i++) {
                    $char = $line[$i];
                    $buffer .= $char;
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($quote !== null) {
                        if ($char === '\\' && $quote !== '`') {
                            $escaped = true;
                        } elseif ($char === $quote) {
                            if (($line[$i + 1] ?? null) === $quote) {
                                $buffer .= $line[++$i];
                            } else {
                                $quote = null;
                            }
                        }
                    } elseif (in_array($char, ["'", '"', '`'], true)) {
                        $quote = $char;
                    } elseif ($char === ';') {
                        $inserts[] = $buffer;
                        $buffer = '';
                        break;
                    }
                }
            }
        } finally {
            fclose($file);
        }
        if ($buffer !== '' || !$inserts) {
            throw new RuntimeException('SQL file has no INSERT data or contains an unfinished INSERT statement.');
        }
        return ['tables' => array_unique($tables), 'inserts' => $inserts];
    }

    public function validate(Connection $connection, array $dump): array
    {
        if ($missing = array_diff(['users', 'roles', 'general_settings'], $dump['tables'])) {
            throw new RuntimeException('Baseline INSERT data is missing for: '.implode(', ', $missing));
        }
        if ($connection->getDriverName() !== 'mysql' || $connection->getConfig('prefix')) {
            throw new RuntimeException('Demo reset requires an unprefixed MySQL/MariaDB database.');
        }
        $pdo = $connection->getPdo();
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $connection->getDatabaseName()) {
            throw new RuntimeException('Active database does not match the configured connection.');
        }
        $tables = [];
        foreach ($pdo->query('SHOW TABLE STATUS')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['Engine'] === null) {
                continue; // Keep views.
            }
            $tables[] = $row['Name'];
        }
        $columns = [];
        foreach ($pdo->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $columns[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
        }
        foreach ($dump['inserts'] as $sql) {
            if (!preg_match('/^INSERT INTO `([^`]+)`\s*\((.*?)\)\s*VALUES\s/si', $sql, $match)) {
                throw new RuntimeException('Expected phpMyAdmin INSERT with explicit columns and VALUES.');
            }
            preg_match_all('/`([^`]+)`/', $match[2], $names);
            if (!isset($columns[$match[1]])) {
                throw new RuntimeException('Baseline data table is missing: '.$match[1]);
            }
            if ($missing = array_diff($names[1], $columns[$match[1]])) {
                throw new RuntimeException('Baseline columns do not match '.$match[1].': '.implode(', ', $missing));
            }
        }
        return $tables;
    }

    public function restore(Connection $connection, array $dump, array $tables): void
    {
        // Use one PDO session so foreign-key checks stay off for the whole reset.
        $pdo = $connection->getPdo();
        $state = $pdo->query('SELECT @@SESSION.foreign_key_checks AS fk, @@SESSION.sql_mode AS mode, @@SESSION.time_zone AS zone')->fetch(PDO::FETCH_ASSOC);
        try {
            $pdo->exec('SET SESSION FOREIGN_KEY_CHECKS=0');
            $pdo->exec("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO'");
            $pdo->exec("SET SESSION time_zone='+00:00'");
            foreach ($tables as $table) {
                $pdo->exec('TRUNCATE TABLE `'.str_replace('`', '``', $table).'`');
            }
            foreach ($dump['inserts'] as $sql) {
                $pdo->exec($sql);
            }
            foreach (['users', 'roles', 'general_settings'] as $table) {
                if (!$pdo->query('SELECT 1 FROM `'.$table.'` LIMIT 1')->fetchColumn()) {
                    throw new RuntimeException('Baseline has no rows in '.$table);
                }
            }
        } finally {
            $pdo->exec('SET SESSION sql_mode='.$pdo->quote($state['mode']));
            $pdo->exec('SET SESSION time_zone='.$pdo->quote($state['zone']));
            $pdo->exec('SET SESSION FOREIGN_KEY_CHECKS='.(int) $state['fk']);
        }
    }
}

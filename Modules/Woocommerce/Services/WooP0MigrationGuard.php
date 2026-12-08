<?php

namespace Modules\Woocommerce\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class WooP0MigrationGuard
{
    public const READY = 'ready';
    public const ALREADY_INSTALLED = 'already_installed';

    private const REQUIRED_COLUMNS = [
        'woo_p0_profiles' => ['setting_id', 'actor_id', 'enabled', 'stock_enabled', 'cutover_at'],
        'woo_p0_product_maps' => ['id', 'setting_id', 'product_id', 'warehouse_id', 'variant_id'],
        'woo_p0_customer_maps' => ['id', 'setting_id', 'remote_identity', 'customer_id'],
        'woo_p0_orders' => ['id', 'setting_id', 'remote_id', 'state', 'sale_id', 'customer_id'],
        'woo_p0_stock' => ['mapping_id', 'generation', 'state'],
        'woo_p0_scans' => ['id', 'setting_id', 'state', 'next_page'],
    ];

    private const REQUIRED_TRIGGERS = [
        'woo_p0_stock_insert' => 'INSERT',
        'woo_p0_stock_update' => 'UPDATE',
        'woo_p0_stock_delete' => 'DELETE',
    ];

    public function assertReadyForInstallation(): string
    {
        $state = $this->installationState();

        if ($state['complete']) {
            return self::ALREADY_INSTALLED;
        }

        if ($state['tables'] !== [] || $state['triggers'] !== []) {
            throw new RuntimeException(
                'Incomplete Woo P0 installation detected. Existing tables: '
                .($state['tables'] === [] ? 'none' : implode(', ', $state['tables']))
                .'; existing triggers: '.($state['triggers'] === [] ? 'none' : implode(', ', $state['triggers']))
                .'. Back up the database and have an administrator reconcile these objects before retrying; the application will not drop or rebuild them automatically.'
            );
        }

        $this->probeTriggerCapability();

        return self::READY;
    }

    public function assertInstallationComplete(): void
    {
        $state = $this->installationState();

        if (!$state['complete']) {
            throw new RuntimeException(
                'Woo P0 migration did not create and validate all six tables and three stock triggers. '
                .'The migration remains pending; inspect the database objects before retrying.'
            );
        }
    }

    protected function installationState(): array
    {
        $tables = [];
        $validTables = true;

        foreach (self::REQUIRED_COLUMNS as $table => $columns) {
            if (!Schema::hasTable($table)) {
                $validTables = false;
                continue;
            }

            $tables[] = $table;
            if (!Schema::hasColumns($table, $columns)) {
                $validTables = false;
            }
        }

        $rows = DB::table('information_schema.TRIGGERS')
            ->select(['TRIGGER_NAME', 'EVENT_MANIPULATION', 'ACTION_TIMING', 'EVENT_OBJECT_TABLE', 'ACTION_STATEMENT'])
            ->where('TRIGGER_SCHEMA', DB::raw('DATABASE()'))
            ->whereIn('TRIGGER_NAME', array_keys(self::REQUIRED_TRIGGERS))
            ->get();
        $triggers = $rows->pluck('TRIGGER_NAME')->sort()->values()->all();
        $validTriggers = count($rows) === count(self::REQUIRED_TRIGGERS);

        foreach ($rows as $row) {
            $statement = strtolower((string) $row->ACTION_STATEMENT);
            $validTriggers = $validTriggers
                && (self::REQUIRED_TRIGGERS[$row->TRIGGER_NAME] ?? null) === strtoupper((string) $row->EVENT_MANIPULATION)
                && strtoupper((string) $row->ACTION_TIMING) === 'AFTER'
                && $row->EVENT_OBJECT_TABLE === 'product_warehouse'
                && str_contains($statement, 'insert into woo_p0_stock')
                && str_contains($statement, 'woo_p0_product_maps')
                && str_contains($statement, 'on duplicate key update');
        }

        return [
            'complete' => $validTables && $validTriggers,
            'tables' => $tables,
            'triggers' => $triggers,
        ];
    }

    protected function probeTriggerCapability(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $table = '__woo_p0_probe_'.$suffix;
        $trigger = '__woo_p0_probe_trigger_'.$suffix;
        $database = DB::connection()->getDatabaseName();
        $tableCreated = false;
        $triggerCreated = false;

        try {
            DB::statement("CREATE TABLE `{$table}` (`id` BIGINT UNSIGNED NOT NULL PRIMARY KEY)");
            $tableCreated = true;
            DB::unprepared("CREATE TRIGGER `{$trigger}` AFTER INSERT ON `{$table}` FOR EACH ROW SET @woo_p0_trigger_probe = NEW.id");
            $triggerCreated = true;
        } catch (QueryException $exception) {
            $server = DB::selectOne('SELECT @@log_bin AS binlog, @@log_bin_trust_function_creators AS trusted, CURRENT_USER() AS account');
            $context = ((int) $server->binlog === 1 && (int) $server->trusted === 0)
                ? ' Binary logging is enabled and log_bin_trust_function_creators is OFF.'
                : '';

            throw new RuntimeException(
                "Woo P0 cannot create its required MySQL triggers using {$server->account}.{$context} "
                .'Grant the application account the TRIGGER privilege and any server privilege MySQL requires, '
                .'or ask the DBA to review and enable log_bin_trust_function_creators. No Woo P0 tables were installed.',
                0,
                $exception
            );
        } finally {
            try {
                if ($triggerCreated) {
                    DB::unprepared("DROP TRIGGER IF EXISTS `{$database}`.`{$trigger}`");
                }
                if ($tableCreated) {
                    DB::statement("DROP TABLE IF EXISTS `{$table}`");
                }
            } catch (Throwable $cleanupException) {
                throw new RuntimeException(
                    "Woo P0 trigger capability probe could not remove temporary object {$table}. Ask the DBA to remove it before retrying.",
                    0,
                    $cleanupException
                );
            }
        }
    }
}

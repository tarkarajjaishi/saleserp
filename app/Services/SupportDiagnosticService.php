<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

/** Local allowlisted metadata only. Never serialize models, SQL, exceptions or log messages. */
class SupportDiagnosticService
{
    private array $indexes = [];
    public const CHILD_LIMIT = 500;
    public const CONTRACT = [
        'inventory' => [
            'products' => ['id', 'qty', 'type'],
            'product_warehouse' => ['id', 'product_id', 'warehouse_id', 'variant_id', 'product_batch_id', 'qty'],
        ],
        'sales' => [
            'sales' => ['id', 'grand_total', 'paid_amount', 'payment_status', 'currency_id', 'exchange_rate', 'sale_status', 'deleted_at', 'voided_at', 'accounting_status', 'return_origin_status'],
            'product_sales' => ['id', 'qty', 'sale_unit_id'],
            'product_returns' => ['id', 'product_sale_id', 'return_id', 'sale_unit_id', 'qty'],
            'returns' => ['id', 'sale_id', 'grand_total', 'accounting_status'],
            'payments' => ['id', 'sale_id', 'return_id', 'amount', 'paying_method', 'currency_id', 'exchange_rate', 'accounting_status'],
        ],
        'payments' => ['sale_payment_intents' => ['id', 'sale_id', 'user_id', 'key_hash']],
        'accounting' => ['journal_entries' => ['id', 'source_type', 'source_id', 'warehouse_id', 'related_journal_entry_id']],
    ];

    public function diagnose(string $area, int $limit, int $after): array
    {
        $this->indexes = [];
        $checks = [];
        $run = function (string $key, callable $callback) use (&$checks): void {
            try { $checks[$key] = $callback(); }
            catch (\Throwable $e) {
                $checks[$key] = ['status' => 'unavailable', 'reason' => $e instanceof \LogicException && $e->getCode() === 4104
                    ? 'required_lookup_index_missing' : 'prerequisite_or_query_failed'];
            }
        };
        $run('schema', fn () => $this->schema($area));
        $run('migrations', fn () => $this->migrations());
        $run('database', function () {
            $driver = DB::connection()->getDriverName();
            $version = $driver === 'sqlite' ? DB::selectOne('select sqlite_version() as v')->v : DB::selectOne('select version() as v')->v;
            preg_match('/\d+\.\d+(?:\.\d+)?/', (string) $version, $match);
            return ['status' => 'info', 'engine' => in_array($driver, ['mysql', 'sqlite', 'pgsql', 'sqlsrv']) ? $driver : 'other',
                'version' => $match[0] ?? 'unknown', 'family' => stripos($version, 'mariadb') !== false ? 'MariaDB' : 'driver_default'];
        });
        $run('runtime', fn () => $this->runtime());
        $run('recent_errors', fn () => $this->recentErrors());
        $run('queue', fn () => $this->queue());
        $checks['scheduler'] = ['status' => 'unknown', 'reason' => 'No durable scheduler heartbeat; verify host cron/task and worker process locally.'];
        if (in_array($area, ['all', 'inventory'])) $run('inventory', fn () => $this->inventory($limit, $after));
        if (in_array($area, ['all', 'sales', 'payments'])) {
            $run('sale_balances', fn () => $this->sales($limit, $after));
            $run('payment_intents', fn () => $this->duplicates('sale_payment_intents', ['sale_id', 'user_id', 'key_hash'], $limit, $after));
        }
        if (in_array($area, ['all', 'sales', 'inventory'])) $run('return_quantities', fn () => $this->returns($limit, $after));
        if (in_array($area, ['all', 'accounting', 'payments'])) $run('journal_postings', fn () => $this->journals($limit, $after));
        return ['format' => 1, 'generated_at' => gmdate(DATE_ATOM), 'build' => $this->build(), 'area' => $area,
            'page_size' => $limit, 'after_id' => $after, 'checks' => $checks,
            'attention_required' => collect($checks)->contains(fn ($c) => !in_array($c['status'], ['ok', 'info'], true)),
            'limitations' => ['Live read-only sample, not a consistent snapshot or certification. No automatic repair.',
                'Counts and IDs describe scan coverage only; no customer records or monetary amounts are exported.',
                'Use each check next_after cursor separately; incomplete checks must not be treated as healthy.']];
    }

    private function schema(string $area): array
    {
        $areas = $area === 'all' ? array_keys(self::CONTRACT) : [$area];
        if (in_array($area, ['inventory', 'payments'])) $areas[] = 'sales';
        if (in_array($area, ['sales', 'payments'])) $areas[] = 'payments';
        if ($area === 'payments') $areas[] = 'accounting';
        $missing = [];
        foreach (array_unique($areas) as $domain) foreach (self::CONTRACT[$domain] as $table => $columns) {
            if (!Schema::hasTable($table)) { $missing[$table] = ['table_missing']; continue; }
            $difference = array_values(array_diff($columns, Schema::getColumnListing($table)));
            if ($difference) $missing[$table] = $difference;
        }
        return ['status' => $missing ? 'findings' : 'ok', 'contract' => 'support-critical-v1', 'missing' => $missing,
            'limitation' => 'Critical standalone columns only; not a full schema/type/index or optional-module audit.'];
    }

    private function migrations(): array
    {
        $expected = array_map(fn ($path) => basename($path, '.php'), glob(database_path('migrations/*.php')) ?: []);
        $actual = DB::table('migrations')->orderBy('id')->limit(5001)->pluck('migration')->all();
        $pending = array_values(array_diff($expected, $actual));
        return ['status' => count($actual) > 5000 ? 'incomplete' : ($pending || array_diff($actual, $expected) ? 'findings' : 'ok'),
            'expected_count' => count($expected), 'recorded_count_bounded' => count($actual), 'pending' => $pending,
            // Unknown DB strings are not copied to the report.
            'unrecognized_count' => count(array_diff($actual, $expected)), 'scope' => 'standalone database/migrations; module/custom migration names omitted'];
    }

    private function runtime(): array
    {
        $problems = [];
        if (PHP_VERSION_ID < 80300 || PHP_VERSION_ID >= 90000) $problems[] = 'php_requires_8_3_or_later_8_x';
        foreach (['bcmath', 'zip', 'pdo'] as $ext) if (!extension_loaded($ext)) $problems[] = 'missing_extension_'.$ext;
        foreach (app(AccountingHealthService::class)->missingPrerequisites() as $ext) $problems[] = 'accounting_requires_'.$ext;
        if (!config('app.key')) $problems[] = 'app_key_missing';
        if (config('app.debug')) $problems[] = 'debug_enabled';
        foreach (['storage' => storage_path(), 'bootstrap_cache' => base_path('bootstrap/cache')] as $label => $path) {
            if (!is_writable($path)) $problems[] = $label.'_not_writable';
        }
        return ['status' => $problems ? 'findings' : 'ok', 'php' => PHP_VERSION, 'laravel' => app()->version(),
            'problems' => array_values(array_unique($problems)), 'config_cached' => app()->configurationIsCached()];
    }

    private function build(): array
    {
        $sha = null;
        try {
            $process = new Process(['git', 'rev-parse', '--verify', 'HEAD'], base_path(), null, null, 2);
            $process->run();
            if ($process->isSuccessful() && preg_match('/\A[0-9a-f]{40}\z/', trim($process->getOutput()))) $sha = trim($process->getOutput());
        } catch (\Throwable $e) { /* Git is optional on shared hosting. */ }
        $version = config('app.version');
        return ['application_version' => is_string($version) && preg_match('/\A\d+\.\d+\.\d+(?:[-+][a-zA-Z0-9.]+)?\z/', $version) ? $version : 'not_configured', 'git_head' => $sha];
    }

    public function recentErrors(): array
    {
        $events = [];
        // Only known Laravel files; no recursive traversal or arbitrary configured paths.
        foreach ([storage_path('logs/laravel.log'), storage_path('logs/laravel-'.date('Y-m-d').'.log')] as $path) {
            if (!is_file($path) || !is_readable($path)) continue;
            $handle = fopen($path, 'rb');
            try {
                $size = fstat($handle)['size'];
                fseek($handle, max(0, $size - 65536));
                if ($size > 65536) fgets($handle); // discard partial first line
                $tail = stream_get_contents($handle, 65536);
            } finally { fclose($handle); }
            foreach (explode("\n", $tail) as $line) {
                if (!preg_match('/^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\] [a-zA-Z0-9_-]+\.(ERROR|CRITICAL|ALERT|EMERGENCY):/', $line, $m)) continue;
                $event = ['at' => $m[1], 'level' => $m[2]];
                if (preg_match('/"correlation_id"\s*:\s*"([0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})"/i', $line, $id)) $event['correlation_id'] = $id[1];
                $events[] = $event;
            }
        }
        usort($events, fn ($a, $b) => strcmp($a['at'], $b['at']));
        return ['status' => $events ? 'findings' : 'info', 'events' => array_slice($events, -20),
            'scope' => 'Last 64 KiB of standard single and today daily logs; messages and context omitted. Other channels unavailable.'];
    }

    private function queue(): array
    {
        $driver = config('queue.default');
        $result = ['status' => 'info', 'driver' => in_array($driver, ['sync', 'database', 'redis', 'sqs', 'null']) ? $driver : 'other', 'worker_liveness' => 'unknown'];
        foreach (['jobs', 'failed_jobs'] as $table) {
            $result[$table] = Schema::hasTable($table) ? DB::table($table)->orderBy('id')->limit(101)->pluck('id')->count() : null;
        }
        if ($result['failed_jobs']) $result['status'] = 'findings';
        $result['count_cap'] = 101;
        return $result;
    }

    private function page(string $table, int $limit, int $after): array
    {
        $rows = DB::table($table)->where('id', '>', $after)->orderBy('id')->limit($limit + 1)->get($this->columns($table));
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);
        return [$rows, ['status' => $more || $after > 0 ? 'incomplete' : 'ok', 'source_table' => $table, 'scanned' => $rows->count(),
            'more' => $more, 'next_after' => $more ? (int) $rows->last()->id : null, 'coverage' => $after > 0 ? 'continuation_page' : 'from_start']];
    }

    /** Reject unindexed foreign-key probes rather than scan an entire customer table. */
    private function indexed(string $table, string|array $column): void
    {
        $columns = (array) $column;
        $this->indexes[$table] ??= Schema::getIndexes($table);
        foreach ($this->indexes[$table] as $index) if (array_slice($index['columns'], 0, count($columns)) === $columns) return;
        throw new \LogicException('Indexed lookup required', 4104);
    }

    private function children(string $table, string $column, $value)
    {
        $this->indexed($table, $column);
        return DB::table($table)->where($column, $value)->limit(self::CHILD_LIMIT + 1)->get($this->columns($table));
    }

    private function columns(string $table): array
    {
        foreach (self::CONTRACT as $tables) if (isset($tables[$table])) return $tables[$table];
        throw new \LogicException('Unknown support table');
    }

    private function inventory(int $limit, int $after): array
    {
        [$rows, $result] = $this->page('products', $limit, $after);
        $duplicates = $mismatches = $skipped = 0;
        foreach ($rows as $row) {
            $stocks = $this->children('product_warehouse', 'product_id', $row->id);
            if ($stocks->count() > self::CHILD_LIMIT) { $skipped++; continue; }
            $identities = [];
            foreach ($stocks as $stock) {
                $key = json_encode([$stock->warehouse_id, $stock->variant_id, $stock->product_batch_id]);
                $identities[$key][] = $stock;
            }
            foreach ($identities as $identity) {
                if (count($identity) < 2) continue;
                $stock = $identity[0];
                // Reuse the stock writer's authoritative null-aware identity scope without locks.
                if (app(StockIdentityService::class)->query((int) $stock->product_id, (int) $stock->warehouse_id,
                    $stock->variant_id, $stock->product_batch_id)->limit(2)->get(['id'])->count() > 1) {
                    $duplicates++;
                    break; // One confirmed duplicate finding per product; no per-tuple query storm.
                }
            }
            if ($row->type === 'standard' && abs((float) $row->qty - $stocks->sum('qty')) > 0.000001) $mismatches++;
        }
        return $this->finish($result, ['products_with_duplicate_identities' => $duplicates, 'master_warehouse_mismatches' => $mismatches], $skipped);
    }

    private function duplicates(string $table, array $columns, int $limit, int $after): array
    {
        [$rows, $result] = $this->page($table, $limit, $after);
        $this->indexed($table, $columns);
        $found = [];
        foreach ($rows as $row) {
            $query = DB::table($table);
            $identity = [];
            foreach ($columns as $column) { $query->where($column, $row->$column); $identity[] = $row->$column; }
            if ($query->limit(2)->get(['id'])->count() > 1) $found[json_encode($identity)] = true;
        }
        return $this->finish($result, ['duplicate_identities_in_page' => count($found)]);
    }

    private function returns(int $limit, int $after): array
    {
        [$rows, $result] = $this->page('product_sales', $limit, $after);
        $bad = $skipped = $unitReview = $missingHeaders = 0;
        foreach ($rows as $row) {
            $returns = $this->children('product_returns', 'product_sale_id', $row->id);
            if ($returns->count() > self::CHILD_LIMIT) { $skipped++; continue; }
            $headers = DB::table('returns')->whereIn('id', $returns->pluck('return_id'))
                ->get(['id', 'accounting_status'])->keyBy('id');
            if ($returns->contains(fn ($r) => !$headers->has($r->return_id))) {
                $missingHeaders++;
                continue;
            }
            $returns = $returns->reject(fn ($r) => in_array($headers[$r->return_id]->accounting_status, ['reversed', 'voided'], true));
            // Historical returns may use different units. Never compare unlike quantities.
            if ($returns->contains(fn ($r) => (int) $r->sale_unit_id !== (int) $row->sale_unit_id)) {
                $unitReview++;
                continue;
            }
            if ($returns->contains(fn ($r) => (float) $r->qty <= 0) || $returns->sum('qty') > (float) $row->qty + 0.000001) $bad++;
        }
        if ($unitReview || $missingHeaders) $result['status'] = 'incomplete';
        return $this->finish($result, ['impossible_sale_return_lines' => $bad], $skipped)
            + ['skipped_unit_review' => $unitReview, 'skipped_missing_return_header' => $missingHeaders,
                'limitation' => 'Linked same-unit sale-return quantities only; other units, legacy unlinked rows, exchanges and purchase returns require domain review.'];
    }

    private function sales(int $limit, int $after): array
    {
        [$rows, $result] = $this->page('sales', $limit, $after);
        $bad = $skipped = 0;
        $service = app(ReceivableReconciliationService::class);
        foreach ($rows as $row) {
            if (!$service->canCollect(new \App\Models\Sale((array) $row))) continue;
            $returns = $this->children('returns', 'sale_id', $row->id);
            $payments = $this->children('payments', 'sale_id', $row->id);
            if ($returns->count() > self::CHILD_LIMIT || $payments->count() > self::CHILD_LIMIT) { $skipped++; continue; }
            $this->indexed('payments', 'return_id');
            $refunds = DB::table('payments')->whereIn('return_id', $returns->pluck('id'))->limit(self::CHILD_LIMIT + 1)->get(['id']);
            $ids = $payments->merge($refunds)->pluck('id')->unique()->all();
            if (count($ids) > self::CHILD_LIMIT) { $skipped++; continue; }
            $balance = $service->joinBalanceComponents(DB::table('sales')->where('sales.id', $row->id), 'sales', [$row->id], $ids)
                ->selectRaw($service->paidExpression().' as paid, '.$service->dueExpression().' as due')->first();
            $status = app(SalePaymentStatusService::class)->derive(
                (float) $balance->paid + (float) $balance->due,
                (float) $balance->paid,
                (int) $row->sale_status
            );
            if (abs((float) $row->paid_amount - (float) $balance->paid) > 0.0001 || (int) $row->payment_status !== $status) $bad++;
        }
        return $this->finish($result, ['sale_representation_disagreements' => $bad], $skipped)
            + ['authority' => 'ReceivableReconciliationService; findings require review, no historical refund policy change.'];
    }

    private function journals(int $limit, int $after): array
    {
        [$rows, $result] = $this->page('journal_entries', $limit, $after);
        $this->indexed('journal_entries', ['source_type', 'source_id']);
        $this->indexed('journal_entries', 'related_journal_entry_id');
        $bad = $skipped = 0;
        foreach ($rows as $row) {
            if ($row->related_journal_entry_id || !$row->source_type || !$row->source_id) continue;
            // Bound candidate families before applying Health Center's active-family predicate.
            $family = DB::table('journal_entries')->where('source_type', $row->source_type)
                ->where('source_id', $row->source_id)
                ->limit(self::CHILD_LIMIT + 1)->pluck('id');
            if ($family->count() > self::CHILD_LIMIT) { $skipped++; continue; }
            $active = DB::table('journal_entries as je')->whereIn('je.id', $family)
                ->where('warehouse_id', $row->warehouse_id)
                ->whereNull('related_journal_entry_id')->whereNotExists(fn ($q) => $q->selectRaw('1')
                    ->from('journal_entries as reversal')->whereColumn('reversal.related_journal_entry_id', 'je.id'));
            if ($active->limit(2)->get(['je.id'])->count() > 1) $bad++;
        }
        return $this->finish($result, ['rows_in_duplicate_active_families' => $bad], $skipped);
    }

    private function finish(array $result, array $counts, int $skipped = 0): array
    {
        if (array_sum($counts)) $result['status'] = 'findings';
        elseif ($skipped) $result['status'] = 'incomplete';
        return $result + ['findings' => $counts, 'skipped_over_child_limit' => $skipped, 'child_limit' => self::CHILD_LIMIT];
    }
}

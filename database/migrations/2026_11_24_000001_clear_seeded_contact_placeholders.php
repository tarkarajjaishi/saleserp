<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Earlier installers seeded the default walk-in customer, default biller and
 * default warehouse with visible placeholder text ("Not configured",
 * "Your Business"). Those strings then appeared in POS, report filters and
 * receipts. Clear only those exact seeded values; any real value, including
 * a differently cased or padded variant typed by a user, is left untouched.
 *
 * Idempotent: a second run finds nothing to change. Not reversible, because
 * the placeholders carry no information worth restoring.
 */
return new class extends Migration
{
    private const PLACEHOLDERS = [
        'customers' => [
            'phone_number' => 'Not configured',
            'address' => 'Not configured',
            'city' => 'Not configured',
        ],
        'billers' => [
            'phone_number' => 'Not configured',
            'address' => 'Not configured',
            'city' => 'Not configured',
            'company_name' => 'Your Business',
        ],
        'warehouses' => [
            'phone_number' => 'Not configured',
            'address' => 'Not configured',
            'city' => 'Not configured',
        ],
    ];

    /** POS and other screens cache these lists; refresh them after a change. */
    private const CACHE_KEYS = [
        'customers' => 'customer_list',
        'billers' => 'biller_list',
        'warehouses' => 'warehouse_list',
    ];

    public function up(): void
    {
        foreach (self::PLACEHOLDERS as $table => $columns) {
            $changed = false;

            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'id')) {
                continue;
            }

            $nullable = $this->nullableColumns($table);

            foreach ($columns as $column => $placeholder) {
                if (!Schema::hasColumn($table, $column)) {
                    continue;
                }

                // MySQL's default collations compare case- and trailing-space-
                // insensitively, so narrow in SQL and confirm the exact bytes in PHP.
                $ids = DB::table($table)
                    ->where($column, $placeholder)
                    ->pluck($column, 'id')
                    ->filter(fn ($value) => $value === $placeholder)
                    ->keys()
                    ->all();

                if ($ids === []) {
                    continue;
                }

                DB::table($table)
                    ->whereIn('id', $ids)
                    ->update([$column => ($nullable[$column] ?? false) ? null : '']);
                $changed = true;
            }

            if ($changed) {
                $this->forgetCachedList(self::CACHE_KEYS[$table]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally empty: placeholder text is not restored.
    }

    private function forgetCachedList(string $key): void
    {
        try {
            cache()->forget($key);
        } catch (\Throwable $e) {
            // A missing or unavailable cache store must not block the data fix;
            // the cached list expires on its own.
        }
    }

    /**
     * @return array<string, bool>
     */
    private function nullableColumns(string $table): array
    {
        $map = [];
        foreach (Schema::getColumns($table) as $column) {
            $map[$column['name']] = (bool) ($column['nullable'] ?? false);
        }

        return $map;
    }
};

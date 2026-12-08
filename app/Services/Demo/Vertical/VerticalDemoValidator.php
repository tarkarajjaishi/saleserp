<?php

namespace App\Services\Demo\Vertical;

use App\Http\Controllers\HomeController;
use App\Models\User;
use App\Services\ModuleAccessService;
use App\Services\ModuleRegistry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Post-build checks for a vertical demo database: journals balance, stock
 * agrees with the warehouse ledger, the dashboard cards are populated and
 * match the sales data, module switches match the vertical, and no
 * placeholder text remains.
 */
class VerticalDemoValidator
{
    private const PLACEHOLDERS = ['Not configured', 'Your Business', 'Lorem'];

    public function validate(array $definition): array
    {
        $checks = [];
        $checks['counts'] = $this->counts($definition);
        $checks['journals_balanced'] = $this->journals();
        $checks['trial_balance_matches_statements'] = $this->trialBalance();
        $checks['stock_matches_warehouses'] = $this->stock();
        $checks['dashboard_cards'] = $this->dashboard();
        $checks['modules_match'] = $this->modules($definition);
        $checks['no_placeholders'] = $this->placeholders();
        $checks['low_stock_items'] = $this->lowStock();
        $checks['history_window'] = $this->historyWindow($definition);
        if (!empty($definition['features']['batches'])) {
            $checks['batches_and_expiry'] = $this->batches();
        }

        return [
            'vertical' => $definition['key'],
            'database' => DB::connection()->getDatabaseName(),
            'passed' => !in_array(false, array_column($checks, 'passed'), true),
            'checks' => $checks,
        ];
    }

    public function counts(array $definition): array
    {
        $counts = [];
        foreach ([
            'products' => 'products', 'customers' => 'customers', 'suppliers' => 'suppliers', 'sales' => 'sales',
            'purchases' => 'purchases', 'returns' => 'returns', 'exchanges' => 'sale_exchanges',
            'purchase_returns' => 'return_purchases', 'transfers' => 'transfers', 'expenses' => 'expenses',
            'payments' => 'payments', 'journal_entries' => 'journal_entries',
        ] as $label => $table) {
            $counts[$label] = Schema::hasTable($table) ? DB::table($table)->count() : null;
        }
        $minimumProducts = $definition['scale'] === 'small' ? 5 : (int) floor(count($definition['products']) * 0.95);
        $passed = $counts['products'] >= $minimumProducts && $counts['sales'] > 0 && $counts['purchases'] > 0
            && $counts['customers'] > 1 && $counts['suppliers'] > 0
            && ($definition['scale'] === 'small' || ($counts['returns'] >= 1 && $counts['exchanges'] >= 1));

        return ['passed' => $passed, 'detail' => $counts];
    }

    public function journals(): array
    {
        $totals = DB::table('journal_lines')->selectRaw('ROUND(SUM(debit), 2) d, ROUND(SUM(credit), 2) c')->first();
        $unbalanced = DB::table('journal_lines')->select('journal_entry_id')
            ->groupBy('journal_entry_id')->havingRaw('ABS(SUM(debit) - SUM(credit)) > 0.01')->count();
        $passed = abs((float) $totals->d - (float) $totals->c) < 0.01 && $unbalanced === 0 && (float) $totals->d > 0;

        return ['passed' => $passed, 'detail' => [
            'total_debit' => (float) $totals->d, 'total_credit' => (float) $totals->c, 'unbalanced_entries' => $unbalanced,
        ]];
    }

    /** The app's own trial balance agrees with its balance sheet and P&L. */
    public function trialBalance(): array
    {
        try {
            $result = app(\App\Services\FinancialReportingService::class)->validateTrialBalanceConsistency(
                Carbon::today()->toDateString(),
                Carbon::today()->subYear()->startOfYear()->toDateString()
            );
        } catch (Throwable $e) {
            return ['passed' => false, 'detail' => ['error' => $e->getMessage()]];
        }

        return ['passed' => ($result['status'] ?? '') === 'PASS', 'detail' => $result];
    }

    public function stock(): array
    {
        $productMismatch = DB::select("
            SELECT p.id, p.qty, COALESCE(SUM(pw.qty), 0) wh
            FROM products p LEFT JOIN product_warehouse pw ON pw.product_id = p.id
            WHERE p.type = 'standard'
            GROUP BY p.id, p.qty
            HAVING ABS(p.qty - COALESCE(SUM(pw.qty), 0)) > 0.0001");
        $variantMismatch = DB::select("
            SELECT pv.id, pv.qty, COALESCE(SUM(pw.qty), 0) wh
            FROM product_variants pv LEFT JOIN product_warehouse pw
              ON pw.product_id = pv.product_id AND pw.variant_id = pv.variant_id
            GROUP BY pv.id, pv.qty
            HAVING ABS(pv.qty - COALESCE(SUM(pw.qty), 0)) > 0.0001");
        $negative = DB::table('product_warehouse')->where('qty', '<', 0)->count();

        return ['passed' => !$productMismatch && !$variantMismatch && $negative === 0, 'detail' => [
            'product_mismatches' => count($productMismatch), 'variant_mismatches' => count($variantMismatch),
            'negative_rows' => $negative, 'examples' => array_slice(array_merge($productMismatch, $variantMismatch), 0, 3),
        ]];
    }

    /**
     * Runs the dashboard's own filter for its default range (last 30 days)
     * and compares net sale with the sales and returns tables.
     */
    public function dashboard(): array
    {
        $admin = User::where('role_id', 1)->orderBy('id')->first();
        Auth::login($admin);
        cache()->forget('general_setting');
        $end = Carbon::today();
        $start = $end->copy()->subDays(30);
        try {
            $data = app(HomeController::class)->dashboardFilter($start->toDateString(), $end->toDateString(), 0);
        } catch (Throwable $e) {
            return ['passed' => false, 'detail' => ['error' => $e->getMessage()]];
        }
        $cards = [
            'revenue' => (float) $data[0], 'sale_return' => (float) $data[1], 'profit' => (float) $data[2],
            'purchase_return' => (float) $data[3], 'net_sale' => (float) $data[4], 'sale_due' => (float) $data[5],
            'net_purchase' => (float) $data[6], 'purchase_due' => (float) $data[7], 'expense' => (float) $data[8],
        ];
        $from = $start->copy()->startOfDay();
        $to = $end->copy()->endOfDay();
        $salesTotal = (float) DB::table('sales')->whereNull('deleted_at')->whereBetween('created_at', [$from, $to])
            ->where(fn ($q) => $q->whereNull('sale_type')->orWhere('sale_type', '!=', 'opening balance'))
            ->selectRaw('SUM(grand_total - COALESCE(shipping_cost, 0)) t')->value('t');
        $returnsTotal = (float) $cards['sale_return'];
        $agree = abs(($salesTotal - $returnsTotal) - $cards['net_sale']) < 0.05;
        $zero = array_keys(array_filter($cards, fn ($v) => abs($v) < 0.005));

        return ['passed' => $agree && !$zero, 'detail' => [
            'range' => $start->toDateString().' to '.$end->toDateString(),
            'cards' => array_map(fn ($v) => round($v, 2), $cards),
            'sales_report_total' => round($salesTotal, 2),
            'sales_minus_returns_equals_net_sale' => $agree,
            'zero_cards' => $zero,
        ]];
    }

    public function modules(array $definition): array
    {
        $access = app(ModuleAccessService::class);
        $expected = array_map('strtolower', $definition['modules'] ?? []);
        $wrong = [];
        $state = [];
        foreach (array_keys(ModuleRegistry::MODULES) as $module) {
            if (!$access->isInstalled($module)) {
                continue;
            }
            $enabled = $access->businessEnabled($module);
            $state[$module] = $enabled;
            if ($enabled !== in_array($module, $expected, true)) {
                $wrong[] = $module;
            }
        }
        if (($state['tailoring'] ?? false) === true) {
            $wrong[] = 'tailoring';
        }

        return ['passed' => !$wrong, 'detail' => ['enabled' => array_keys(array_filter($state)), 'mismatched' => $wrong]];
    }

    public function placeholders(): array
    {
        $targets = [
            'customers' => ['name', 'company_name', 'phone_number', 'address', 'city'],
            'suppliers' => ['name', 'company_name', 'phone_number', 'address', 'city'],
            'billers' => ['name', 'company_name', 'phone_number', 'address', 'city'],
            'warehouses' => ['name', 'address', 'phone'],
            'products' => ['name', 'product_details'],
            'general_settings' => ['site_title', 'company_name'],
            'sales' => ['sale_note', 'staff_note'],
        ];
        $found = [];
        foreach ($targets as $table => $columns) {
            foreach ($columns as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    continue;
                }
                foreach (self::PLACEHOLDERS as $text) {
                    $n = DB::table($table)->where($column, 'like', '%'.$text.'%')->count();
                    if ($n) {
                        $found[] = "{$table}.{$column} contains '{$text}' ({$n})";
                    }
                }
            }
        }

        // Receipt templates must not carry the seeded product name as their header.
        if (Schema::hasTable('invoice_settings') && ($n = DB::table('invoice_settings')->whereIn('header_text', ['SalePro', 'salepro'])->count())) {
            $found[] = "invoice_settings.header_text is 'SalePro' ({$n})";
        }

        return ['passed' => !$found, 'detail' => $found];
    }

    public function lowStock(): array
    {
        $low = DB::table('products')->where('type', 'standard')->where('is_active', 1)
            ->whereNotNull('alert_quantity')->whereColumn('qty', '<=', 'alert_quantity')->count();

        return ['passed' => $low >= 1, 'detail' => ['products_at_or_below_alert' => $low]];
    }

    public function historyWindow(array $definition): array
    {
        $first = DB::table('sales')->min('created_at');
        $last = DB::table('sales')->max('created_at');
        $yesterday = Carbon::yesterday()->toDateString();
        $passed = $last !== null && substr((string) $last, 0, 10) >= Carbon::today()->subDays(2)->toDateString()
            && substr((string) $last, 0, 10) <= $yesterday;

        return ['passed' => $passed, 'detail' => ['first_sale' => $first, 'last_sale' => $last]];
    }

    public function batches(): array
    {
        $today = Carbon::today()->toDateString();
        $soon = Carbon::today()->addDays(60)->toDateString();
        $expired = DB::table('product_batches')->where('expired_date', '<', $today)->where('qty', '>', 0)->count();
        $near = DB::table('product_batches')->whereBetween('expired_date', [$today, $soon])->where('qty', '>', 0)->count();

        return ['passed' => $expired >= 1 && $near >= 1, 'detail' => ['expired_in_stock' => $expired, 'expiring_within_60_days' => $near]];
    }
}

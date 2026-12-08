<?php

namespace Modules\AIAssistant\Services;

use App\Services\Read\SalesReadService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class NetProductMovementService
{
    public function __construct(
        private ?SalesReadService $salesReadService = null
    ) {
        $this->salesReadService ??= app(SalesReadService::class);
    }

    /**
     * Resolve scope components.
     *
     * @return array{0: bool, 1: array<int>, 2: int|null}
     */
    public function resolveScope(AssistantAccessContext|WarehouseScope $context): array
    {
        $isRestricted = $context instanceof WarehouseScope ? $context->isRestricted : $context->isRestrictedWarehouseAccess;
        $allowedWarehouseIds = $context instanceof WarehouseScope ? $context->warehouseIds : $context->allowedWarehouseIds;
        $ownUserId = $context->ownUserId;

        return [$isRestricted, $allowedWarehouseIds, $ownUserId];
    }

    /**
     * Get net product and variant movement across sales, returns, and exchanges for a given period.
     * Returns a Collection keyed by "product_{productId}_variant_{variantId}".
     *
     * @return Collection<string, array{
     *     product_id: int,
     *     variant_id: int|null,
     *     gross_qty: float,
     *     return_qty: float,
     *     exchange_new_qty: float,
     *     exchange_return_qty: float,
     *     net_qty: float,
     *     gross_revenue: float,
     *     return_revenue: float,
     *     exchange_new_revenue: float,
     *     exchange_return_revenue: float,
     *     net_revenue: float
     * }>
     */
    public function getMovementByProductAndVariant(
        AssistantAccessContext|WarehouseScope $context,
        ?string $startDate = null,
        ?string $endDate = null,
        array $filters = []
    ): Collection {
        [$isRestricted, $allowedWarehouseIds, $ownUserId] = $this->resolveScope($context);

        if ($isRestricted && empty($allowedWarehouseIds)) {
            return collect();
        }

        // 1. Gross sales
        $salesQuery = DB::table('product_sales')
            ->join('sales', 'product_sales.sale_id', '=', 'sales.id');

        $this->salesReadService->applyActiveLifecycle($salesQuery, 'sales');

        if ($isRestricted) {
            $salesQuery->whereIn('sales.warehouse_id', $allowedWarehouseIds);
        }
        if (!empty($filters['warehouse_id'])) {
            $salesQuery->where('sales.warehouse_id', (int) $filters['warehouse_id']);
        }
        if ($ownUserId !== null) {
            $salesQuery->where('sales.user_id', $ownUserId);
        }
        if ($startDate !== null) {
            $salesQuery->whereDate('sales.created_at', '>=', $startDate);
        }
        if ($endDate !== null) {
            $salesQuery->whereDate('sales.created_at', '<=', $endDate);
        }
        if (!empty($filters['product_id'])) {
            $salesQuery->where('product_sales.product_id', (int) $filters['product_id']);
        }

        $salesRows = $salesQuery->select(
            'product_sales.product_id',
            'product_sales.variant_id',
            DB::raw('COALESCE(SUM(product_sales.qty), 0) as gross_qty'),
            DB::raw('COALESCE(SUM(product_sales.total), 0) as gross_revenue')
        )->groupBy('product_sales.product_id', 'product_sales.variant_id')->get();

        // 2. Returns (scoped by original sale user ID if ownUserId is set)
        $returnsQuery = DB::table('product_returns')
            ->join('returns', 'product_returns.return_id', '=', 'returns.id')
            ->where(function ($q) {
                $q->whereNull('returns.accounting_status')
                    ->orWhereNotIn('returns.accounting_status', ['reversed', 'voided']);
            });

        if ($ownUserId !== null) {
            $returnsQuery->join('sales', 'returns.sale_id', '=', 'sales.id')
                ->where('sales.user_id', $ownUserId);
            $this->salesReadService->applyActiveLifecycle($returnsQuery, 'sales');
        }

        if ($isRestricted) {
            $returnsQuery->whereIn('returns.warehouse_id', $allowedWarehouseIds);
        }
        if (!empty($filters['warehouse_id'])) {
            $returnsQuery->where('returns.warehouse_id', (int) $filters['warehouse_id']);
        }
        if ($startDate !== null) {
            $returnsQuery->whereDate('returns.created_at', '>=', $startDate);
        }
        if ($endDate !== null) {
            $returnsQuery->whereDate('returns.created_at', '<=', $endDate);
        }
        if (!empty($filters['product_id'])) {
            $returnsQuery->where('product_returns.product_id', (int) $filters['product_id']);
        }

        $returnRows = $returnsQuery->select(
            'product_returns.product_id',
            'product_returns.variant_id',
            DB::raw('COALESCE(SUM(product_returns.qty), 0) as return_qty'),
            DB::raw('COALESCE(SUM(product_returns.total), 0) as return_revenue')
        )->groupBy('product_returns.product_id', 'product_returns.variant_id')->get();

        // 3. Exchanges (new vs returned, scoped by original sale user ID if ownUserId is set)
        $hasExchanges = Schema::hasTable('product_exchanges') && Schema::hasTable('sale_exchanges');
        $exchangeRows = collect();

        if ($hasExchanges) {
            $hasVariantCol = Schema::hasColumn('product_exchanges', 'variant_id');
            $exchangeQuery = DB::table('product_exchanges')
                ->join('sale_exchanges', 'product_exchanges.exchange_id', '=', 'sale_exchanges.id');

            if ($ownUserId !== null) {
                $exchangeQuery->join('sales', 'sale_exchanges.sale_id', '=', 'sales.id')
                    ->where('sales.user_id', $ownUserId);
                $this->salesReadService->applyActiveLifecycle($exchangeQuery, 'sales');
            }

            if ($isRestricted) {
                $exchangeQuery->whereIn('sale_exchanges.warehouse_id', $allowedWarehouseIds);
            }
            if (!empty($filters['warehouse_id'])) {
                $exchangeQuery->where('sale_exchanges.warehouse_id', (int) $filters['warehouse_id']);
            }
            if ($startDate !== null) {
                $exchangeQuery->whereDate('sale_exchanges.created_at', '>=', $startDate);
            }
            if ($endDate !== null) {
                $exchangeQuery->whereDate('sale_exchanges.created_at', '<=', $endDate);
            }
            if (!empty($filters['product_id'])) {
                $exchangeQuery->where('product_exchanges.product_id', (int) $filters['product_id']);
            }

            $selectCols = [
                'product_exchanges.product_id',
                'product_exchanges.type',
                DB::raw('COALESCE(SUM(product_exchanges.qty), 0) as ex_qty'),
                DB::raw('COALESCE(SUM(product_exchanges.total), 0) as ex_revenue'),
            ];

            if ($hasVariantCol) {
                $selectCols[] = 'product_exchanges.variant_id';
                $groupByCols = ['product_exchanges.product_id', 'product_exchanges.variant_id', 'product_exchanges.type'];
            } else {
                $selectCols[] = DB::raw('NULL as variant_id');
                $groupByCols = ['product_exchanges.product_id', 'product_exchanges.type'];
            }

            $exchangeRows = $exchangeQuery->select($selectCols)->groupBy($groupByCols)->get();
        }

        // Map everything by composite key
        $result = collect();

        $makeKey = fn ($pid, $vid) => "p_{$pid}_v_" . ($vid ?? '0');

        foreach ($salesRows as $r) {
            $key = $makeKey($r->product_id, $r->variant_id);
            $result->put($key, [
                'product_id' => (int) $r->product_id,
                'variant_id' => $r->variant_id ? (int) $r->variant_id : null,
                'gross_qty' => (float) $r->gross_qty,
                'return_qty' => 0.0,
                'exchange_new_qty' => 0.0,
                'exchange_return_qty' => 0.0,
                'net_qty' => (float) $r->gross_qty,
                'gross_revenue' => (float) $r->gross_revenue,
                'return_revenue' => 0.0,
                'exchange_new_revenue' => 0.0,
                'exchange_return_revenue' => 0.0,
                'net_revenue' => (float) $r->gross_revenue,
            ]);
        }

        foreach ($returnRows as $r) {
            $key = $makeKey($r->product_id, $r->variant_id);
            $entry = $result->get($key, [
                'product_id' => (int) $r->product_id,
                'variant_id' => $r->variant_id ? (int) $r->variant_id : null,
                'gross_qty' => 0.0,
                'return_qty' => 0.0,
                'exchange_new_qty' => 0.0,
                'exchange_return_qty' => 0.0,
                'net_qty' => 0.0,
                'gross_revenue' => 0.0,
                'return_revenue' => 0.0,
                'exchange_new_revenue' => 0.0,
                'exchange_return_revenue' => 0.0,
                'net_revenue' => 0.0,
            ]);

            $entry['return_qty'] += (float) $r->return_qty;
            $entry['return_revenue'] += (float) $r->return_revenue;
            $result->put($key, $entry);
        }

        foreach ($exchangeRows as $r) {
            $key = $makeKey($r->product_id, $r->variant_id);
            $entry = $result->get($key, [
                'product_id' => (int) $r->product_id,
                'variant_id' => $r->variant_id ? (int) $r->variant_id : null,
                'gross_qty' => 0.0,
                'return_qty' => 0.0,
                'exchange_new_qty' => 0.0,
                'exchange_return_qty' => 0.0,
                'net_qty' => 0.0,
                'gross_revenue' => 0.0,
                'return_revenue' => 0.0,
                'exchange_new_revenue' => 0.0,
                'exchange_return_revenue' => 0.0,
                'net_revenue' => 0.0,
            ]);

            if ($r->type === 'new') {
                $entry['exchange_new_qty'] += (float) $r->ex_qty;
                $entry['exchange_new_revenue'] += (float) $r->ex_revenue;
            } else {
                $entry['exchange_return_qty'] += (float) $r->ex_qty;
                $entry['exchange_return_revenue'] += (float) $r->ex_revenue;
            }
            $result->put($key, $entry);
        }

        // Finalize net computations
        return $result->map(function ($item) {
            $netQty = ($item['gross_qty'] + $item['exchange_new_qty']) - ($item['return_qty'] + $item['exchange_return_qty']);
            $netRev = ($item['gross_revenue'] + $item['exchange_new_revenue']) - ($item['return_revenue'] + $item['exchange_return_revenue']);

            $item['net_qty'] = max(0.0, $netQty);
            $item['net_revenue'] = max(0.0, $netRev);

            return $item;
        });
    }

    /**
     * Get net movements as an object collection for easy consumption by skills, evaluators, and tests.
     *
     * @param \DateTimeInterface|string|null $startDate
     * @param \DateTimeInterface|string|null $endDate
     * @param array<int> $warehouseIds
     * @param int|null $ownUserId
     * @param array $filters
     * @return Collection<int, object>
     */
    public function getNetMovements(
        \DateTimeInterface|string|null $startDate = null,
        \DateTimeInterface|string|null $endDate = null,
        array $warehouseIds = [],
        ?int $ownUserId = null,
        array $filters = []
    ): Collection {
        $scope = new WarehouseScope(
            isRestricted: !empty($warehouseIds),
            warehouseIds: $warehouseIds,
            ownUserId: $ownUserId
        );

        $startStr = $startDate instanceof \DateTimeInterface ? $startDate->format('Y-m-d') : $startDate;
        $endStr = $endDate instanceof \DateTimeInterface ? $endDate->format('Y-m-d') : $endDate;

        $rawMovements = $this->getMovementByProductAndVariant($scope, $startStr, $endStr, $filters);

        return $rawMovements->map(function ($item) {
            $totalReturned = (float) $item['return_qty'] + (float) $item['exchange_return_qty'];
            $grossSold = (float) $item['gross_qty'];
            $exchangeNew = (float) $item['exchange_new_qty'];
            $exchangeReturned = (float) $item['exchange_return_qty'];
            $returned = (float) $item['return_qty'];
            $netSold = (float) $item['net_qty'];

            return (object) [
                'productId' => (int) $item['product_id'],
                'variantId' => $item['variant_id'] !== null ? (int) $item['variant_id'] : null,
                'grossQuantitySold' => $grossSold,
                'quantityReturned' => $totalReturned,
                'standardReturnQuantity' => $returned,
                'exchangeNewQuantity' => $exchangeNew,
                'exchangeReturnQuantity' => $exchangeReturned,
                'netQuantitySold' => $netSold,
                'grossRevenue' => (float) $item['gross_revenue'],
                'revenueReturned' => (float) $item['return_revenue'] + (float) $item['exchange_return_revenue'],
                'netRevenue' => (float) $item['net_revenue'],
                'product_id' => (int) $item['product_id'],
                'variant_id' => $item['variant_id'] !== null ? (int) $item['variant_id'] : null,
                'gross_qty' => $grossSold,
                'return_qty' => $totalReturned,
                'net_qty' => $netSold,
            ];
        })->values();
    }

    /**
     * Get dead stock candidates evaluated at (product_id, variant_id, warehouse_id) level.
     * Criteria: Stock > 0 on hand, and net sold qty <= 0 in the last $deadStockDays days.
     *
     * @return array{
     *     total_count: int,
     *     rows: array<array{
     *         product_id: int,
     *         variant_id: int|null,
     *         warehouse_id: int,
     *         product: string,
     *         stock: float,
     *         unit_cost: float,
     *         sample_cost: float,
     *         last_sale: string
     *     }>,
     *     total_capital_tied_up: float
     * }
     */
    public function getDeadStockCandidates(
        AssistantAccessContext|WarehouseScope $context,
        int $deadStockDays = 90,
        int $limit = 10,
        array $filters = []
    ): array {
        [$isRestricted, $allowedWarehouseIds, $ownUserId] = $this->resolveScope($context);

        if ($isRestricted && empty($allowedWarehouseIds)) {
            return ['total_count' => 0, 'rows' => [], 'total_capital_tied_up' => 0.0];
        }

        if ($ownUserId !== null) {
            return ['total_count' => 0, 'rows' => [], 'total_capital_tied_up' => 0.0];
        }

        $cutoffDate = Carbon::yesterday()->subDays($deadStockDays - 1)->startOfDay()->toDateTimeString();

        // 1. Stock on hand per (product_id, variant_id, warehouse_id)
        $stockQuery = DB::table('product_warehouse')
            ->join('products', 'product_warehouse.product_id', '=', 'products.id')
            ->where('products.is_active', true)
            ->where('product_warehouse.qty', '>', 0);

        if ($isRestricted) {
            $stockQuery->whereIn('product_warehouse.warehouse_id', $allowedWarehouseIds);
        }
        if (!empty($filters['warehouse_id'])) {
            $stockQuery->where('product_warehouse.warehouse_id', (int) $filters['warehouse_id']);
        }
        if (!empty($filters['product_id'])) {
            $stockQuery->where('product_warehouse.product_id', (int) $filters['product_id']);
        }

        // Left join product_variants to get item_code and additional_cost
        $stockQuery->leftJoin('product_variants', function ($join) {
            $join->on('product_warehouse.product_id', '=', 'product_variants.product_id')
                ->whereColumn('product_warehouse.variant_id', 'product_variants.variant_id');
        });

        // Left join variants to get variant name
        $stockQuery->leftJoin('variants', 'product_warehouse.variant_id', '=', 'variants.id');

        $stockRows = $stockQuery->select(
            'product_warehouse.product_id',
            'product_warehouse.variant_id',
            'product_warehouse.warehouse_id',
            'product_warehouse.qty as stock_qty',
            'products.name as product_name',
            'products.code as product_code',
            'products.cost as product_cost',
            'product_variants.item_code as variant_code',
            'product_variants.additional_cost as variant_additional_cost',
            'variants.name as variant_name'
        )->get();

        if ($stockRows->isEmpty()) {
            return ['total_count' => 0, 'rows' => [], 'total_capital_tied_up' => 0.0];
        }

        // 2. Query movement in the analysis period for each distinct (product_id, variant_id, warehouse_id)
        // Gross sales in cutoff period
        $salesQuery = DB::table('product_sales')
            ->join('sales', 'product_sales.sale_id', '=', 'sales.id')
            ->where('sales.created_at', '>=', $cutoffDate);
        $this->salesReadService->applyActiveLifecycle($salesQuery, 'sales');

        if ($isRestricted) {
            $salesQuery->whereIn('sales.warehouse_id', $allowedWarehouseIds);
        }
        if (!empty($filters['warehouse_id'])) {
            $salesQuery->where('sales.warehouse_id', (int) $filters['warehouse_id']);
        }

        $salesMap = $salesQuery->select(
            'product_sales.product_id',
            'product_sales.variant_id',
            'sales.warehouse_id',
            DB::raw('COALESCE(SUM(product_sales.qty), 0) as qty')
        )->groupBy('product_sales.product_id', 'product_sales.variant_id', 'sales.warehouse_id')
        ->get()
        ->keyBy(fn ($r) => "{$r->product_id}_{$r->variant_id}_{$r->warehouse_id}");

        // Returns in cutoff period
        $returnsQuery = DB::table('product_returns')
            ->join('returns', 'product_returns.return_id', '=', 'returns.id')
            ->where(function ($q) {
                $q->whereNull('returns.accounting_status')
                    ->orWhereNotIn('returns.accounting_status', ['reversed', 'voided']);
            })
            ->where('returns.created_at', '>=', $cutoffDate);

        if ($isRestricted) {
            $returnsQuery->whereIn('returns.warehouse_id', $allowedWarehouseIds);
        }
        if (!empty($filters['warehouse_id'])) {
            $returnsQuery->where('returns.warehouse_id', (int) $filters['warehouse_id']);
        }

        $returnsMap = $returnsQuery->select(
            'product_returns.product_id',
            'product_returns.variant_id',
            'returns.warehouse_id',
            DB::raw('COALESCE(SUM(product_returns.qty), 0) as qty')
        )->groupBy('product_returns.product_id', 'product_returns.variant_id', 'returns.warehouse_id')
        ->get()
        ->keyBy(fn ($r) => "{$r->product_id}_{$r->variant_id}_{$r->warehouse_id}");

        // Exchanges in cutoff period
        $hasExchanges = Schema::hasTable('product_exchanges') && Schema::hasTable('sale_exchanges');
        $exchangeNewMap = collect();
        $exchangeRetMap = collect();

        if ($hasExchanges) {
            $hasVariantCol = Schema::hasColumn('product_exchanges', 'variant_id');
            $exQuery = DB::table('product_exchanges')
                ->join('sale_exchanges', 'product_exchanges.exchange_id', '=', 'sale_exchanges.id')
                ->where('sale_exchanges.created_at', '>=', $cutoffDate);

            if ($isRestricted) {
                $exQuery->whereIn('sale_exchanges.warehouse_id', $allowedWarehouseIds);
            }
            if (!empty($filters['warehouse_id'])) {
                $exQuery->where('sale_exchanges.warehouse_id', (int) $filters['warehouse_id']);
            }

            if ($hasVariantCol) {
                $exRows = $exQuery->select(
                    'product_exchanges.product_id',
                    'product_exchanges.variant_id',
                    'sale_exchanges.warehouse_id',
                    'product_exchanges.type',
                    DB::raw('COALESCE(SUM(product_exchanges.qty), 0) as qty')
                )->groupBy('product_exchanges.product_id', 'product_exchanges.variant_id', 'sale_exchanges.warehouse_id', 'product_exchanges.type')->get();

                foreach ($exRows as $er) {
                    $k = "{$er->product_id}_{$er->variant_id}_{$er->warehouse_id}";
                    if ($er->type === 'new') {
                        $exchangeNewMap->put($k, (float) $er->qty);
                    } else {
                        $exchangeRetMap->put($k, (float) $er->qty);
                    }
                }
            }
        }

        // All-time last sale query per (product_id, variant_id, warehouse_id)
        $lastSaleQuery = DB::table('product_sales')
            ->join('sales', 'product_sales.sale_id', '=', 'sales.id');
        $this->salesReadService->applyActiveLifecycle($lastSaleQuery, 'sales');

        if ($isRestricted) {
            $lastSaleQuery->whereIn('sales.warehouse_id', $allowedWarehouseIds);
        }
        if (!empty($filters['warehouse_id'])) {
            $lastSaleQuery->where('sales.warehouse_id', (int) $filters['warehouse_id']);
        }

        $lastSaleMap = $lastSaleQuery->select(
            'product_sales.product_id',
            'product_sales.variant_id',
            'sales.warehouse_id',
            DB::raw('MAX(sales.created_at) as last_sale_at')
        )->groupBy('product_sales.product_id', 'product_sales.variant_id', 'sales.warehouse_id')
        ->get()
        ->keyBy(fn ($r) => "{$r->product_id}_{$r->variant_id}_{$r->warehouse_id}");

        $candidates = [];
        $totalCapital = 0.0;

        foreach ($stockRows as $row) {
            $k = "{$row->product_id}_{$row->variant_id}_{$row->warehouse_id}";

            $grossSalesQty = (float) ($salesMap->get($k)?->qty ?? 0.0);
            $returnsQty = (float) ($returnsMap->get($k)?->qty ?? 0.0);
            $exNewQty = (float) ($exchangeNewMap->get($k) ?? 0.0);
            $exRetQty = (float) ($exchangeRetMap->get($k) ?? 0.0);

            $netMovement = ($grossSalesQty + $exNewQty) - ($returnsQty + $exRetQty);

            // Dead stock: positive stock and net sales in analysis window <= 0
            if ($netMovement <= 0) {
                $stock = (float) $row->stock_qty;
                $unitCost = (float) ($row->product_cost ?? 0.0) + (float) ($row->variant_additional_cost ?? 0.0);
                $sampleCost = round($stock * $unitCost, 2);
                $totalCapital += $sampleCost;

                $lastSale = $lastSaleMap->get($k)?->last_sale_at;

                $displayName = $row->product_name;
                if (!empty($row->variant_name)) {
                    $code = $row->variant_code ?: $row->product_code;
                    $displayName .= " - {$row->variant_name} ({$code})";
                } else {
                    $displayName .= " ({$row->product_code})";
                }

                $candidates[] = [
                    'product_id' => (int) $row->product_id,
                    'variant_id' => $row->variant_id ? (int) $row->variant_id : null,
                    'warehouse_id' => (int) $row->warehouse_id,
                    'product' => $displayName,
                    'stock' => $stock,
                    'unit_cost' => round($unitCost, 2),
                    'sample_cost' => $sampleCost,
                    'total_cost' => $sampleCost,
                    'last_sale' => $lastSale ? Carbon::parse($lastSale)->format('Y-m-d') : 'Never Sold',
                    'last_sale_raw' => $lastSale,
                ];
            }
        }

        // Sort candidates: never sold first, then oldest last sale date
        usort($candidates, function ($a, $b) {
            if ($a['last_sale_raw'] === null && $b['last_sale_raw'] !== null) {
                return -1;
            }
            if ($a['last_sale_raw'] !== null && $b['last_sale_raw'] === null) {
                return 1;
            }
            if ($a['last_sale_raw'] === null && $b['last_sale_raw'] === null) {
                return $b['stock'] <=> $a['stock'];
            }

            return strcmp($a['last_sale_raw'], $b['last_sale_raw']);
        });

        $totalCount = count($candidates);
        $limitedRows = array_slice($candidates, 0, $limit);

        return [
            'total_count' => $totalCount,
            'rows' => $limitedRows,
            'total_capital_tied_up' => round($totalCapital, 2),
        ];
    }
}

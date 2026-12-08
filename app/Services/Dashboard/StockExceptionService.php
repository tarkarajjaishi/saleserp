<?php

namespace App\Services\Dashboard;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Read-only current-stock exceptions. Quantities come from product_warehouse,
 * never products.qty, notification rows, or reconstructed movement history.
 */
class StockExceptionService
{
    public const TYPES = ['low_stock', 'oversold', 'expiry'];

    public function query(string $type, ?int $warehouseId, string $search = ''): Builder
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unknown stock exception type.');
        }

        $source = match ($type) {
            'low_stock' => $this->lowStock($warehouseId),
            'oversold' => $this->oversold($warehouseId),
            'expiry' => $this->expiry($warehouseId),
        };

        // Apply filtering outside the aggregate/union query. This keeps search
        // parameterized and makes aliases consistent for every exception type.
        $query = DB::query()->fromSub($source, 'stock_rows')->select('stock_rows.*');
        if ($search !== '') {
            $query->where(function (Builder $filter) use ($search) {
                $filter->where('stock_rows.product_name', 'like', '%'.$search.'%')
                    ->orWhere('stock_rows.product_code', 'like', '%'.$search.'%');
            });
        }

        return match ($type) {
            'low_stock' => $query->orderBy('product_name')->orderBy('warehouse_name'),
            'oversold' => $query->orderBy('current_qty')->orderBy('product_name'),
            'expiry' => $query->orderBy('expiry_date')->orderBy('product_name'),
        };
    }

    /** Cache only already-authorized scopes; the short TTL bounds dashboard work. */
    public function summary(?int $warehouseId, array $types): array
    {
        $counts = [];
        foreach ($types as $type) {
            if (!in_array($type, self::TYPES, true)) {
                continue;
            }

            $counts[$type] = Cache::remember(
                $this->cacheKey($warehouseId, $type),
                now()->addSeconds(45),
                function () use ($type, $warehouseId) {
                    $rows = clone $this->query($type, $warehouseId);

                    return DB::query()->fromSub($rows->reorder(), 'stock_exception_rows')->count();
                }
            );
        }

        return $counts;
    }

    private function cacheKey(?int $warehouseId, string $type): string
    {
        $connection = DB::connection();
        $config = $connection->getConfig();
        $context = [
            'tenant' => function_exists('tenant') ? tenant('id') : null,
            'connection' => $connection->getName(),
            'driver' => $config['driver'] ?? null,
            'host' => $config['host'] ?? null,
            'port' => $config['port'] ?? null,
            'database' => $connection->getDatabaseName(),
            'application' => config('app.url'),
        ];

        return 'wave32:stock-exception:v2:'
            .hash('sha256', json_encode($context, JSON_UNESCAPED_SLASHES))
            .':'.(int) ($warehouseId ?? 0).':'.$type;
    }

    private function stockBase(?int $warehouseId): Builder
    {
        $query = DB::table('product_warehouse as pw')
            ->join('products as p', 'p.id', '=', 'pw.product_id')
            ->join('warehouses as w', 'w.id', '=', 'pw.warehouse_id')
            ->where('p.is_active', 1)
            ->where('w.is_active', 1)
            ->where('p.type', 'standard');

        if ($warehouseId !== null) {
            $query->where('pw.warehouse_id', $warehouseId);
        }

        return $query;
    }

    private function lowStock(?int $warehouseId): Builder
    {
        $assigned = $this->stockBase($warehouseId)
            ->whereNotNull('p.alert_quantity')
            ->where('p.alert_quantity', '>', 0)
            ->selectRaw('p.id as product_id, p.name as product_name, p.code as product_code, w.id as warehouse_id, w.name as warehouse_name, SUM(pw.qty) as current_qty, p.alert_quantity as threshold_qty, GREATEST(p.alert_quantity - SUM(pw.qty), 0) as suggested_qty, NULL as batch_no, NULL as expiry_date, NULL as variant_id, NULL as variant_name, NULL as product_batch_id, NULL as imei_number, ? as assignment_status', ['assigned'])
            ->groupBy('p.id', 'p.name', 'p.code', 'p.alert_quantity', 'w.id', 'w.name')
            ->havingRaw('SUM(pw.qty) < p.alert_quantity');

        if ($warehouseId !== null) {
            return $assigned;
        }

        // A global operator needs visibility of active stock-tracked products that
        // have never been assigned to any warehouse. We intentionally do not
        // manufacture one zero row per warehouse, and restricted users never see
        // this global diagnostic pseudo-row.
        $unassigned = DB::table('products as p')
            ->where('p.is_active', 1)
            ->where('p.type', 'standard')
            ->whereNotNull('p.alert_quantity')
            ->where('p.alert_quantity', '>', 0)
            ->whereNotExists(function (Builder $stock) {
                $stock->selectRaw('1')
                    ->from('product_warehouse as missing_pw')
                    ->whereColumn('missing_pw.product_id', 'p.id');
            })
            ->selectRaw('p.id as product_id, p.name as product_name, p.code as product_code, NULL as warehouse_id, ? as warehouse_name, 0 as current_qty, p.alert_quantity as threshold_qty, p.alert_quantity as suggested_qty, NULL as batch_no, NULL as expiry_date, NULL as variant_id, NULL as variant_name, NULL as product_batch_id, NULL as imei_number, ? as assignment_status', ['Unassigned', 'unassigned']);

        return $assigned->unionAll($unassigned);
    }

    private function oversold(?int $warehouseId): Builder
    {
        // Identity-level negatives must not be cancelled by another batch,
        // variant, serial number, or positive duplicate row.
        return $this->stockBase($warehouseId)
            ->leftJoin('product_batches as pb', 'pb.id', '=', 'pw.product_batch_id')
            ->leftJoin('variants as v', 'v.id', '=', 'pw.variant_id')
            ->where('pw.qty', '<', 0)
            ->selectRaw('p.id as product_id, p.name as product_name, p.code as product_code, w.id as warehouse_id, w.name as warehouse_name, pw.qty as current_qty, p.alert_quantity as threshold_qty, NULL as suggested_qty, pb.batch_no as batch_no, pb.expired_date as expiry_date, pw.variant_id as variant_id, v.name as variant_name, pw.product_batch_id as product_batch_id, pw.imei_number as imei_number, ? as assignment_status', ['assigned']);
    }

    private function expiry(?int $warehouseId): Builder
    {
        // Less than tomorrow + 30 days means expired, today, and the next 30
        // calendar days are included; day 31 is excluded.
        $exclusiveEnd = Carbon::today()->addDays(31)->toDateString();

        return $this->stockBase($warehouseId)
            ->join('product_batches as pb', function ($join) {
                $join->on('pb.id', '=', 'pw.product_batch_id')
                    ->on('pb.product_id', '=', 'pw.product_id');
            })
            ->leftJoin('variants as v', 'v.id', '=', 'pw.variant_id')
            ->whereNotNull('pb.expired_date')
            ->where('pb.expired_date', '<', $exclusiveEnd)
            ->selectRaw('p.id as product_id, p.name as product_name, p.code as product_code, w.id as warehouse_id, w.name as warehouse_name, SUM(pw.qty) as current_qty, p.alert_quantity as threshold_qty, NULL as suggested_qty, pb.batch_no as batch_no, pb.expired_date as expiry_date, pw.variant_id as variant_id, v.name as variant_name, pb.id as product_batch_id, pw.imei_number as imei_number, ? as assignment_status', ['assigned'])
            ->groupBy('p.id', 'p.name', 'p.code', 'p.alert_quantity', 'w.id', 'w.name', 'pb.id', 'pb.batch_no', 'pb.expired_date', 'pw.variant_id', 'v.name', 'pw.imei_number')
            ->havingRaw('SUM(pw.qty) > 0');
    }
}

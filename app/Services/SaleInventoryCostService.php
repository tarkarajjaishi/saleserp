<?php

namespace App\Services;

use App\Models\AccountingConfig;
use App\Models\JournalEntry;
use App\Models\Sale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Inventory cost for the optional per-sale posting mode.
 *
 * Costs are the weighted receipt cost from InventoryValuationService at the
 * moment of posting (purchases, production output and positive adjustments).
 * This is not a perpetual moving-average ledger: an edited sale is re-costed
 * at the then-current weighted cost, so the book inventory can drift from the
 * stock valuation when purchase prices change. A periodic inventory close
 * posts only that difference and reconciles it.
 *
 * Supported: standard stock products (digital and service lines carry no
 * cost). Rejected with a clear message: combo products, restaurant ingredient
 * consumption and imported stock layers.
 */
class SaleInventoryCostService
{
    public const MODE_PERIODIC = 'periodic';
    public const MODE_PER_SALE = 'per_sale';
    public const SOURCE_SUBTYPE = 'inventory_cost';

    private const COSTED_SALE_STATUSES = [1, 5, 6];

    public function isPerSale(): bool
    {
        return AccountingConfig::find(1)?->inventory_posting_mode === self::MODE_PER_SALE;
    }

    /**
     * Cost of a completed sale. Saves each line's cost on product_sales.accounting_cogs.
     * Pending and draft sales have no stock issue yet and return zero.
     */
    public function saleCost($sale): string
    {
        if (!in_array((int) $sale->sale_status, self::COSTED_SALE_STATUSES, true)) {
            return '0.0000';
        }
        $label = 'sale ' . ($sale->reference_no ?? $sale->id);
        if (($sale->pos_workflow ?? null) === 'restaurant') {
            throw new RuntimeException('Per-sale inventory posting does not support restaurant ingredient consumption (' . $label . ').');
        }
        if (Schema::hasTable('sale_import_cost_allocations')
            && DB::table('sale_import_cost_allocations')->where('sale_id', $sale->id)->exists()) {
            throw new RuntimeException('Per-sale inventory posting does not support imported stock layers (' . $label . ').');
        }

        $lines = DB::table('product_sales as ps')
            ->join('products as p', 'p.id', '=', 'ps.product_id')
            ->leftJoin('units as u', 'u.id', '=', 'ps.sale_unit_id')
            ->where('ps.sale_id', $sale->id)
            ->orderBy('ps.id')
            ->select('ps.id', 'ps.product_id', 'ps.variant_id', 'ps.qty', 'ps.sale_unit_id',
                'p.type', 'p.name', 'p.code', 'u.operator', 'u.operation_value')
            ->get();
        if ($lines->isEmpty()) {
            throw new RuntimeException('Completed ' . $label . ' has no saved product lines for COGS posting.');
        }

        $costs = $this->currentCosts((int) $sale->warehouse_id, $lines);
        $total = '0.0000';
        foreach ($lines as $line) {
            if (!$this->carriesStockCost($line)) {
                continue;
            }
            $amount = $this->currentLineCost($line, $costs, (float) $line->qty);
            DB::table('product_sales')->where('id', $line->id)->update(['accounting_cogs' => $amount]);
            $total = bcadd($total, $amount, 4);
        }

        return $total;
    }

    /**
     * Inventory restored by a sale return.
     *
     * A linked return restores the original sale-line cost from
     * product_sales.accounting_cogs, pro rata for partial returns; the return
     * that completes a line restores exactly what remains, so repeated returns
     * add up to the original cost. A return without a sale is restored at the
     * current weighted cost in its warehouse. Each line's amount is saved on
     * product_returns.accounting_cogs.
     */
    public function returnCost($return): string
    {
        if ((int) $return->sale_id <= 0) {
            return $this->unlinkedReturnCost($return);
        }

        $lines = DB::table('product_returns as pr')
            ->leftJoin('product_sales as ps', 'ps.id', '=', 'pr.product_sale_id')
            ->leftJoin('products as p', 'p.id', '=', 'pr.product_id')
            ->where('pr.return_id', $return->id)
            ->orderBy('pr.id')
            ->select('pr.id', 'pr.product_sale_id', 'pr.product_id', 'pr.qty', 'ps.qty as sold_qty',
                'ps.accounting_cogs as sold_cogs', 'p.type', 'p.name', 'p.code')
            ->get();
        $saleHasCostHistory = $this->hasCostHistory(Sale::class, (int) $return->sale_id);
        $total = '0.0000';
        foreach ($lines as $line) {
            if (!$this->carriesStockCost($line)) {
                continue;
            }
            if ($line->sold_cogs === null && !$saleHasCostHistory) {
                // The sale was posted before per-sale mode: its stock never left
                // Inventory in the ledger, so the return must not restore it.
                continue;
            }
            if ($line->sold_cogs === null || (float) $line->sold_qty <= 0 || (float) $line->qty <= 0) {
                throw new RuntimeException('Original sale cost is unavailable for returned product ' . $this->productLabel($line) . '.');
            }
            $previous = DB::table('product_returns')
                ->where('product_sale_id', $line->product_sale_id)
                ->where('id', '<', $line->id)
                ->selectRaw('COALESCE(SUM(qty), 0) returned_qty, COALESCE(SUM(accounting_cogs), 0) returned_cogs,
                    COALESCE(SUM(CASE WHEN accounting_cogs IS NULL THEN 1 ELSE 0 END), 0) missing_cost_count')
                ->first();
            if ((int) $previous->missing_cost_count > 0) {
                throw new RuntimeException('An earlier return of product ' . $this->productLabel($line) . ' has no saved inventory cost.');
            }
            $remaining = (float) $line->sold_qty - (float) $previous->returned_qty;
            $amount = (float) $line->qty >= $remaining - 0.000001
                ? bcsub((string) $line->sold_cogs, (string) $previous->returned_cogs, 4)
                : $this->money((float) $line->sold_cogs * (float) $line->qty / (float) $line->sold_qty);
            DB::table('product_returns')->where('id', $line->id)->update(['accounting_cogs' => $amount]);
            $total = bcadd($total, $amount, 4);
        }

        return $total;
    }

    /**
     * Cost of an exchange: `out` for replacement items issued at the current
     * weighted cost, `in` for items coming back. A returned item linked to an
     * original sale line comes back at that line's saved cost, pro rata; an
     * unlinked item comes back at the current weighted cost.
     *
     * @return array{out: string, in: string}
     */
    public function exchangeCost($exchange): array
    {
        $sale = Sale::find($exchange->sale_id);
        $warehouseId = (int) ($exchange->warehouse_id ?: ($sale?->warehouse_id ?? 0));
        $hasSourceLine = Schema::hasColumn('product_exchanges', 'source_product_sale_id');
        $lines = DB::table('product_exchanges as pe')
            ->join('products as p', 'p.id', '=', 'pe.product_id')
            ->leftJoin('units as u', 'u.id', '=', 'pe.sale_unit_id')
            ->when($hasSourceLine, fn ($query) => $query
                ->leftJoin('product_sales as ps', 'ps.id', '=', 'pe.source_product_sale_id')
                ->leftJoin('units as su', 'su.id', '=', 'ps.sale_unit_id'))
            ->where('pe.exchange_id', $exchange->id)
            ->orderBy('pe.id')
            ->select(array_merge(
                ['pe.id', 'pe.product_id', 'pe.variant_id', 'pe.qty', 'pe.sale_unit_id', 'pe.type',
                    'p.type as product_type', 'p.name', 'p.code', 'u.operator', 'u.operation_value'],
                $hasSourceLine
                    ? ['ps.id as sold_line_id', 'ps.qty as sold_qty', 'ps.sale_unit_id as sold_unit_id',
                        'ps.accounting_cogs as sold_cogs', 'su.operator as sold_operator', 'su.operation_value as sold_operation_value']
                    : []
            ))
            ->get()
            ->map(function ($line) {
                $line->line_type = $line->type;
                $line->type = $line->product_type;
                return $line;
            });
        if ($sale && ($sale->pos_workflow ?? null) === 'restaurant') {
            throw new RuntimeException('Per-sale inventory posting does not support restaurant ingredient consumption (exchange ' . ($exchange->reference_no ?? $exchange->id) . ').');
        }

        $costs = $this->currentCosts($warehouseId, $lines);
        $saleHasCostHistory = $sale ? $this->hasCostHistory(Sale::class, (int) $sale->id) : false;
        $out = '0.0000';
        $in = '0.0000';
        foreach ($lines as $line) {
            if (!$this->carriesStockCost($line)) {
                continue;
            }
            if ($line->line_type === 'new') {
                $out = bcadd($out, $this->currentLineCost($line, $costs, (float) $line->qty), 4);
                continue;
            }
            if (!empty($line->sold_line_id)) {
                if ($line->sold_cogs === null) {
                    if (!$saleHasCostHistory) {
                        continue; // Sold before per-sale mode; see returnCost().
                    }
                    throw new RuntimeException('Original sale cost is unavailable for exchanged product ' . $this->productLabel($line) . '.');
                }
                $soldBase = $this->baseQuantity((float) $line->sold_qty, (int) $line->sold_unit_id,
                    $line->sold_operator, $line->sold_operation_value, $line);
                $returnedBase = $this->baseQuantity((float) $line->qty, (int) $line->sale_unit_id,
                    $line->operator, $line->operation_value, $line);
                $amount = $returnedBase >= $soldBase - 0.000001
                    ? $this->money((float) $line->sold_cogs)
                    : $this->money((float) $line->sold_cogs * $returnedBase / $soldBase);
                $in = bcadd($in, $amount, 4);
                continue;
            }
            $in = bcadd($in, $this->currentLineCost($line, $costs, (float) $line->qty), 4);
        }

        return ['out' => $out, 'in' => $in];
    }

    private function unlinkedReturnCost($return): string
    {
        $lines = DB::table('product_returns as pr')
            ->join('products as p', 'p.id', '=', 'pr.product_id')
            ->leftJoin('units as u', 'u.id', '=', 'pr.sale_unit_id')
            ->where('pr.return_id', $return->id)
            ->orderBy('pr.id')
            ->select('pr.id', 'pr.product_id', 'pr.variant_id', 'pr.qty', 'pr.sale_unit_id',
                'p.type', 'p.name', 'p.code', 'u.operator', 'u.operation_value')
            ->get();
        $costs = $this->currentCosts((int) $return->warehouse_id, $lines);
        $total = '0.0000';
        foreach ($lines as $line) {
            if (!$this->carriesStockCost($line)) {
                continue;
            }
            $amount = $this->currentLineCost($line, $costs, (float) $line->qty);
            DB::table('product_returns')->where('id', $line->id)->update(['accounting_cogs' => $amount]);
            $total = bcadd($total, $amount, 4);
        }

        return $total;
    }

    private function currentCosts(int $warehouseId, Collection $lines): Collection
    {
        return app(InventoryValuationService::class)->weightedReceiptCosts(
            $warehouseId,
            $lines->filter(fn ($line) => $this->carriesStockCost($line))->pluck('product_id')->all()
        );
    }

    /** Digital and service lines carry no stock cost; anything except standard stock is rejected. */
    private function carriesStockCost(object $line): bool
    {
        if (in_array($line->type, ['digital', 'service'], true)) {
            return false;
        }
        if ($line->type === 'combo') {
            throw new RuntimeException('Per-sale inventory posting does not support combo product ' . $this->productLabel($line) . '.');
        }
        if ($line->type !== 'standard') {
            throw new RuntimeException('Per-sale inventory posting requires standard stock; product ' . $this->productLabel($line) . ' is of type "' . $line->type . '".');
        }

        return true;
    }

    private function currentLineCost(object $line, Collection $costs, float $quantity): string
    {
        $item = $costs->get($line->product_id . ':' . (int) ($line->variant_id ?: 0));
        if (!$item || in_array($item->source, ['missing_cost', 'product_cost_fallback_zero_receipt_history'], true)) {
            throw new RuntimeException('Inventory cost is missing for product ' . $this->productLabel($line) . '.');
        }
        $base = $this->baseQuantity($quantity, (int) $line->sale_unit_id, $line->operator, $line->operation_value, $line);

        return $this->money($base * (float) $item->cost);
    }

    private function baseQuantity(float $quantity, int $unitId, $operator, $operationValue, object $line): float
    {
        if ($quantity <= 0) {
            throw new RuntimeException('Quantity must be positive for product ' . $this->productLabel($line) . '.');
        }
        if ($unitId <= 0) {
            return $quantity;
        }
        if (!in_array($operator, ['*', '/'], true) || (float) $operationValue <= 0) {
            throw new RuntimeException('Unit conversion is missing for product ' . $this->productLabel($line) . '.');
        }

        return $operator === '*' ? $quantity * (float) $operationValue : $quantity / (float) $operationValue;
    }

    private function hasCostHistory(string $sourceType, int $sourceId): bool
    {
        return JournalEntry::where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('source_subtype', self::SOURCE_SUBTYPE)
            ->exists();
    }

    private function productLabel(object $line): string
    {
        $name = trim((string) ($line->name ?? ''));
        $code = trim((string) ($line->code ?? ''));

        return $name !== ''
            ? '"' . $name . '"' . ($code !== '' ? ' (' . $code . ')' : '')
            : '#' . $line->product_id;
    }

    private function money(float $amount): string
    {
        return number_format(round($amount, 4), 4, '.', '');
    }
}

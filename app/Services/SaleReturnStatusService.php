<?php

namespace App\Services;

use App\Models\{Product_Sale, ProductReturn, Returns, Sale, Unit};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Return state comes from valid source-linked quantities, never a browser flag. */
class SaleReturnStatusService
{
    public function reconcile(int $saleId): void
    {
        if (!DB::transactionLevel()) throw new \LogicException('Return status requires the mutation transaction.');
        $sale = Sale::whereKey($saleId)->lockForUpdate()->firstOrFail();
        if ($sale->voided_at || in_array($sale->accounting_status, ['voided', 'reversed'], true) || (int) $sale->sale_status === 3) return;
        $lines = Product_Sale::where('sale_id', $saleId)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($lines->isEmpty()) return;
        $headers = Returns::where('sale_id', $saleId)->where(fn ($q) => $q->whereNull('accounting_status')->orWhereNotIn('accounting_status', ['reversed', 'voided']))
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $returned = [];
        foreach (ProductReturn::whereIn('return_id', $headers)->orderBy('id')->lockForUpdate()->get() as $row) {
            $line = $row->product_sale_id ? $lines->get($row->product_sale_id) : null;
            if (!$row->product_sale_id) {
                $matches = $lines->filter(fn ($candidate) => $this->tuple($candidate) === $this->tuple($row));
                if ($matches->count() === 1) $line = $matches->first();
            }
            if (!$line || $this->tuple($line) !== $this->tuple($row)) {
                throw ValidationException::withMessages(['product_sale_id' => 'Historical return source is ambiguous; reconcile it before changing return status.']);
            }
            $base = bcmul((string) $row->qty, $this->factor($row->sale_unit_id), 12);
            $sourceQty = bcdiv($base, $this->factor($line->sale_unit_id), 6);
            $returned[$line->id] = bcadd($returned[$line->id] ?? '0', $sourceQty, 6);
        }
        $full = $lines->every(fn ($line) => bccomp($returned[$line->id] ?? '0', (string) $line->qty, 6) >= 0);
        if ($full && (int) $sale->sale_status !== 4) {
            $sale->return_origin_status = $sale->sale_status;
            $sale->sale_status = 4;
            $sale->save();
        } elseif (!$full && (int) $sale->sale_status === 4 && $sale->return_origin_status !== null) {
            $sale->sale_status = $sale->return_origin_status;
            $sale->return_origin_status = null;
            $sale->save();
        }
        // A legacy status 4 has no reliable previous workflow state. Do not guess
        // one or rewrite historical records merely because this code was installed.
        $balance = app(ReceivableReconciliationService::class)->invoiceBalances([$saleId])->get($saleId);
        $sale->payment_status = app(SalePaymentStatusService::class)->derive(
            (float) $sale->grand_total - (float) $balance->returned,
            (float) $balance->net_paid,
            (int) $sale->sale_status
        );
        $sale->save();
        if ($sale->pos_workflow === 'restaurant' && in_array((int) $sale->sale_status, [5, 6], true)
            && class_exists(\Modules\Restaurant\Http\Controllers\KitchenController::class)) {
            app(\Modules\Restaurant\Http\Controllers\KitchenController::class)->syncParentSaleStatus($saleId);
        }
    }

    private function tuple($row): string
    {
        return implode(':', [(int) $row->product_id, (int) $row->variant_id, (int) $row->product_batch_id]);
    }

    private function factor($id): string
    {
        if (!$id) return '1';
        $unit = Unit::find($id);
        if (!$unit || !in_array($unit->operator, ['*', '/'], true) || (float) $unit->operation_value <= 0) {
            throw ValidationException::withMessages(['sale_unit' => 'Original return unit conversion is unavailable.']);
        }
        return $unit->operator === '*' ? (string) $unit->operation_value : bcdiv('1', (string) $unit->operation_value, 12);
    }
}

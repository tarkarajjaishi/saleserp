<?php

namespace Modules\Restaurant\Services;

use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\SaleValidationException;
use App\Models\Product_Sale;
use App\Models\Product_Warehouse;
use App\Models\Sale;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\Domain\SaleDomainService;
use App\Services\Domain\TaxCalculationService;
use App\Services\ImportCostAllocationService;
use App\Services\ReceivableReconciliationService;
use App\Services\RewardPointService;
use App\Services\SalePaymentStatusService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Restaurant\Http\Controllers\KitchenController;

final class RestaurantCourseService
{
    public function __construct(
        private SaleDomainService $sales,
        private TaxCalculationService $taxes,
        private AccountingService $accounting,
    ) {}

    public function append(int $saleId, array $data, User $actor): array
    {
        $identity = hash('sha256', json_encode(['restaurant.course.v1', $saleId, $data['idempotency_key']], JSON_THROW_ON_ERROR));
        $intent = collect($data)->except('idempotency_key')->all();
        $fingerprint = hash('sha256', json_encode([$actor->id, $saleId, $intent], JSON_THROW_ON_ERROR));
        $existing = DB::table('sale_command_receipts')->where('identity', $identity)->first();
        if ($existing) {
            return $this->replay($existing, $actor, $fingerprint, $saleId);
        }

        try {
            return DB::transaction(function () use ($saleId, $data, $actor, $identity, $fingerprint) {
                $sale = Sale::whereKey($saleId)->lockForUpdate()->firstOrFail();
                $this->authorize($sale, $actor);

                DB::table('sale_command_receipts')->insert([
                    'identity' => $identity,
                    'fingerprint' => $fingerprint,
                    'actor_id' => $actor->id,
                    'warehouse_id' => $sale->warehouse_id,
                    'sale_id' => $sale->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $payload = $this->linePayload($data, $sale);
                $resolved = $this->sales->resolveAndLockSaleLines($payload, $actor, (int) $sale->warehouse_id, 5);
                $payload = $this->taxes->reconcileSaleTotals(
                    $payload,
                    (int) (data_get(cache()->get('general_setting'), 'decimal', 2) ?: 2),
                    $actor,
                    $resolved
                );

                $this->deductStock($resolved, (int) $sale->warehouse_id);
                $lineIds = $this->persistLines($sale, $payload, $resolved);

                $sale->item = (int) $sale->item + count($lineIds);
                $sale->total_qty = (float) $sale->total_qty + (float) $payload['total_qty'];
                $sale->total_discount = (float) $sale->total_discount + (float) $payload['total_discount'];
                $sale->total_tax = (float) $sale->total_tax + (float) $payload['total_tax'];
                $sale->total_price = (float) $sale->total_price + (float) $payload['total_price'];
                $taxable = max(0, (float) $sale->total_price - (float) $sale->order_discount);
                $sale->order_tax = round($taxable * ((float) $sale->order_tax_rate / 100), 4);
                $sale->grand_total = round(
                    (float) $sale->total_price + (float) $sale->order_tax + (float) $sale->shipping_cost
                    - (float) $sale->order_discount - (float) $sale->coupon_discount,
                    4
                );
                // The receivable service owns return credits, net refunds and
                // payment currency conversion. A course changes only the invoice
                // total; leave paid_amount to payment writers so the legacy
                // no-receipt fallback cannot subtract a refund a second time.
                $balance = app(ReceivableReconciliationService::class)->invoiceBalances([$sale->id])->get($sale->id);
                $paid = (float) $balance->net_paid;
                $outstanding = round((float) $balance->due + (float) $sale->grand_total - (float) $balance->grand_total, 4);
                $sale->sale_status = 5;
                $sale->payment_status = app(SalePaymentStatusService::class)->derive(
                    $paid + $outstanding,
                    $paid,
                    (int) $sale->sale_status
                );
                $sale->save();
                app(KitchenController::class)->syncParentSaleStatus((int) $sale->id);
                $sale->refresh();

                $reverse = $this->accounting->reverseTransaction(Sale::class, $sale->id, '_reversed', ['points_earned', 'points_reversed']);
                if (!$reverse->success) {
                    throw new \RuntimeException($reverse->error ?: 'Unable to reverse the prior sale journal.');
                }
                $posted = $this->accounting->recordSale($sale->fresh(), 'sale_updated');
                if (!$posted->success) {
                    throw new \RuntimeException($posted->error ?: 'Unable to post the updated restaurant sale.');
                }
                app(RewardPointService::class)->reconcileSale($sale->fresh());

                $result = [
                    'version' => 1,
                    'sale_id' => (int) $sale->id,
                    'line_ids' => $lineIds,
                    'grand_total' => (float) $sale->grand_total,
                    'paid' => $paid,
                    'outstanding' => max(0, $outstanding),
                ];
                DB::table('sale_command_receipts')->where('identity', $identity)->update([
                    'result' => json_encode($result, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);

                return $result + ['outcome' => 'created'];
            }, 3);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
            $winner = DB::table('sale_command_receipts')->where('identity', $identity)->first();
            if (!$winner || !$winner->result) {
                throw $exception;
            }
            return $this->replay($winner, $actor, $fingerprint, $saleId);
        }
    }

    private function authorize(Sale $sale, User $actor): void
    {
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $sale->warehouse_id, $actor);
        abort_unless($actor->can('sales-edit') || (int) $actor->role_id <= 2, 403);
        if ($sale->pos_workflow !== 'restaurant') {
            abort(404);
        }
        if ((int) $sale->sale_status === 1) {
            throw ValidationException::withMessages(['sale_id' => 'This restaurant order is completed and immutable.']);
        }
        if (!in_array((int) $sale->sale_status, [5, 6], true)) {
            throw ValidationException::withMessages(['sale_id' => 'Additional courses require an open kitchen-submitted restaurant order.']);
        }
        if ((int) ($actor->service_staff ?? 0) === 1 && (int) $sale->waiter_id !== (int) $actor->id) {
            abort(403);
        }
    }

    private function linePayload(array $data, Sale $sale): array
    {
        $payload = $data;
        unset($payload['idempotency_key']);
        $payload['warehouse_id'] = (int) $sale->warehouse_id;
        $payload['customer_id'] = (int) $sale->customer_id;
        $payload['sale_status'] = 5;
        $payload['order_discount'] = 0;
        $payload['order_tax_rate'] = 0;
        $payload['shipping_cost'] = 0;
        $payload['coupon_discount'] = 0;
        $payload['paid_amount'] = 0;
        return $payload;
    }

    private function deductStock(array $resolved, int $warehouseId): void
    {
        $demand = $resolved['__demand'];
        $locked = $resolved['__locked'];
        $soldSerials = [];
        foreach ($resolved as $key => $line) {
            if (!is_int($key) || !$line['product_warehouse'] || !$line['sold_imeis']) continue;
            $stockId = (int) $line['product_warehouse']->id;
            $soldSerials[$stockId] = array_merge($soldSerials[$stockId] ?? [], $line['sold_imeis']);
        }
        foreach ($demand['productDemand'] as $id => $qty) {
            $product = $locked['products']->get($id);
            if ($product && !in_array($product->type, ['combo', 'digital', 'service'], true)) {
                $product->decrement('qty', $qty);
            }
        }
        foreach ($demand['variantDemand'] as $id => $qty) {
            if ($variant = $locked['variants']->get($id)) $variant->decrement('qty', $qty);
        }
        foreach ($demand['batchDemand'] as $id => $qty) {
            if ($batch = $locked['batches']->get($id)) $batch->decrement('qty', $qty);
        }
        foreach ($demand['pwDemand'] as $stock) {
            if ($stock['model']) {
                $model = $stock['model'];
                $model->qty = (float) $model->qty - (float) $stock['demand'];
                if (isset($soldSerials[$model->id])) {
                    $available = array_values(array_filter(array_map('trim', explode(',', (string) $model->imei_number))));
                    $remaining = array_values(array_diff($available, $soldSerials[$model->id]));
                    $model->imei_number = $remaining ? implode(',', $remaining) : null;
                }
                $model->save();
            } else {
                Product_Warehouse::create([
                    'product_id' => $stock['pid'], 'variant_id' => $stock['vid'] ?: null,
                    'product_batch_id' => $stock['bid'] ?: null, 'warehouse_id' => $warehouseId,
                    'qty' => -$stock['demand'],
                ]);
            }
        }
    }

    private function persistLines(Sale $sale, array $payload, array $resolved): array
    {
        $ids = [];
        foreach ($resolved as $i => $line) {
            if (!is_int($i)) continue;
            $price = $payload['reconciled_lines'][$i];
            $created = Product_Sale::create([
                'sale_id' => $sale->id, 'product_id' => $line['product_id'],
                'product_batch_id' => $line['product_batch_id'], 'variant_id' => $line['variant_id'],
                'product_variant_id' => $line['product_variant_id'], 'qty' => $line['qty'],
                'sale_unit_id' => $line['sale_unit_id'], 'net_unit_price' => $price['net_unit_price'],
                'discount' => $price['discount'], 'tax_rate' => $price['tax_rate'],
                'tax' => $price['tax'], 'total' => $price['total'], 'imei_number' => $line['imei_number'],
                'kitchen_status' => 0, 'is_delivered' => 0,
            ]);
            $ids[] = (int) $created->id;
            app(ImportCostAllocationService::class)->allocateSaleCost($sale, $created, (float) $line['deduct_qty'], (float) $line['qty']);
            foreach ($line['resolved_modifiers'] as $modifier) {
                DB::table('product_sale_modifiers')->insert($modifier + [
                    'product_sale_id' => $created->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            app(\App\Services\RestaurantInventoryDispositionService::class)->capture($sale, $created, $line);
        }
        return $ids;
    }

    private function replay(object $receipt, User $actor, string $fingerprint, int $saleId): array
    {
        if ((int) $receipt->actor_id !== (int) $actor->id || (int) $receipt->sale_id !== $saleId || !hash_equals($receipt->fingerprint, $fingerprint)) {
            throw new IdempotencyConflictException('Course command identity already has different intent.');
        }
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $receipt->warehouse_id, $actor);
        if (!$receipt->result) throw new SaleValidationException('The course command is still being committed. Please retry.');
        return json_decode($receipt->result, true, 512, JSON_THROW_ON_ERROR) + ['outcome' => 'replayed'];
    }
}

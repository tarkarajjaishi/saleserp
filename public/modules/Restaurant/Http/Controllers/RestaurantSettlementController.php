<?php

namespace Modules\Restaurant\Http\Controllers;

use App\Exceptions\SaleValidationException;
use App\Models\Account;
use App\Models\Sale;
use App\Services\SalePaymentService;
use App\Services\WarehouseAccessService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Restaurant\Entities\Reservations;

class RestaurantSettlementController extends Controller
{
    public function show(int $saleId)
    {
        return response()->json(['status' => 'success', 'settlement' => $this->summary($saleId)]);
    }

    public function pay(Request $request, int $saleId, SalePaymentService $payments)
    {
        abort_unless(Auth::user()?->can('sale-payment-add') || (int) Auth::user()?->role_id <= 2, 403);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'paid_by_id' => ['required', Rule::in(['1', '3'])],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $sale = $this->restaurantSale($saleId);
        if ((int) $sale->sale_status === 1) {
            throw ValidationException::withMessages(['sale_id' => 'This restaurant order is already settled and locked.']);
        }

        // SalePaymentService serializes on the sale and resolves durable intents
        // before validating a new receipt against the authoritative balance.
        // A balance check here would reject a successful final-payment retry.

        $accountId = (int) (Account::where('is_default', true)->value('id') ?? Account::value('id') ?? 0);
        if (!$accountId) {
            throw ValidationException::withMessages(['account_id' => 'A payment account must be configured before settlement.']);
        }

        try {
            $outcome = $payments->createPayment([
                'sale_id' => $sale->id,
                'amount' => $data['amount'],
                'paying_amount' => $data['amount'],
                'change' => 0,
                'paid_by_id' => $data['paid_by_id'],
                'account_id' => $accountId,
                'currency_id' => $sale->currency_id,
                'exchange_rate' => $sale->exchange_rate ?: 1,
                'idempotency_key' => $data['idempotency_key'],
                'payment_note' => 'Restaurant POS settlement',
            ], Auth::user());
        } catch (SaleValidationException $exception) {
            throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
        }

        return response()->json([
            'status' => 'success',
            'payment_id' => (int) ($outcome['payment_id'] ?? 0),
            'settlement' => $this->summary($saleId),
        ]);
    }

    public function complete(int $saleId)
    {
        abort_unless(Auth::user()?->can('sales-edit') || (int) Auth::user()?->role_id <= 2, 403);

        DB::transaction(function () use ($saleId) {
            $sale = Sale::whereKey($saleId)->lockForUpdate()->firstOrFail();
            app(WarehouseAccessService::class)->authorizeWarehouse((int) $sale->warehouse_id);
            $this->assertRestaurant($sale);

            if ((int) $sale->sale_status === 1) {
                return;
            }

            $balance = app(\App\Services\ReceivableReconciliationService::class)->invoiceBalances([$sale->id])->get($sale->id);
            $collected = (float) $balance->net_paid;
            if ((float) $balance->due > 0.0001) {
                throw ValidationException::withMessages(['payment' => 'The full outstanding balance must be paid before completion.']);
            }

            $activeKitchenItems = DB::table('product_sales')
                ->join('products', 'product_sales.product_id', '=', 'products.id')
                ->where('product_sales.sale_id', $sale->id)
                ->whereNotNull('products.kitchen_id')
                ->where('products.kitchen_id', '>', 0)
                ->where('product_sales.kitchen_status', '<', 3)
                ->whereRaw('product_sales.qty > COALESCE(product_sales.return_qty, 0)')
                ->lockForUpdate()
                ->exists();
            if ($activeKitchenItems) {
                throw ValidationException::withMessages(['kitchen' => 'Kitchen items must be served before the table can be released. Payment remains recorded.']);
            }

            $sale->paid_amount = $collected;
            $sale->payment_status = 4;
            if ((int) $sale->sale_status !== 4) $sale->sale_status = 1;
            $sale->save();
        });

        return response()->json(['status' => 'success', 'settlement' => $this->summary($saleId)]);
    }

    private function summary(int $saleId): array
    {
        $sale = $this->restaurantSale($saleId);
        $payments = $sale->payments()->orderBy('id')->get(['id', 'amount', 'paying_method', 'payment_reference', 'created_at']);
        $balance = app(\App\Services\ReceivableReconciliationService::class)->invoiceBalances([$sale->id])->get($sale->id);
        $paid = (float) $balance->net_paid;
        $activeKitchen = DB::table('product_sales')
            ->join('products', 'product_sales.product_id', '=', 'products.id')
            ->where('product_sales.sale_id', $sale->id)
            ->whereNotNull('products.kitchen_id')->where('products.kitchen_id', '>', 0)
            ->where('product_sales.kitchen_status', '<', 3)
            ->whereRaw('product_sales.qty > COALESCE(product_sales.return_qty, 0)')->exists();

        $transferTables = [];
        if ($sale->table_id && (int) $sale->sale_status !== 1) {
            $statusMap = \Modules\Restaurant\Services\TableOccupancyService::getTableStatusMap((int) $sale->warehouse_id);
            $reservedTableIds = Reservations::where('date', now()->format('d-m-Y'))->pluck('table_id')->map(fn ($id) => (int) $id);
            $transferTables = collect($statusMap)
                ->filter(fn ($table) => $table['status'] === 'available'
                    && (int) $table['id'] !== (int) $sale->table_id
                    && !$reservedTableIds->contains((int) $table['id']))
                ->map(fn ($table) => ['id' => (int) $table['id'], 'name' => $table['name']])
                ->values()->all();
        }

        return [
            'sale_id' => (int) $sale->id,
            'reference_no' => $sale->reference_no,
            'subtotal' => (float) $sale->total_price,
            'discount' => (float) ($sale->total_discount + $sale->order_discount),
            'tax' => (float) ($sale->total_tax + $sale->order_tax),
            'total' => (float) $sale->grand_total,
            'paid' => $paid,
            'outstanding' => max(0, round((float) $balance->due, 4)),
            'payment_status' => (int) $sale->payment_status,
            'sale_status' => (int) $sale->sale_status,
            'locked' => (int) $sale->sale_status === 1,
            'active_kitchen' => $activeKitchen,
            'can_complete' => (float) $balance->due <= 0.0001 && !$activeKitchen && !in_array((int) $sale->sale_status, [1, 4], true),
            'payments' => $payments->map(fn ($payment) => [
                'id' => (int) $payment->id,
                'reference' => $payment->payment_reference,
                'method' => $payment->paying_method,
                'amount' => (float) $payment->amount,
                'created_at' => optional($payment->created_at)->toIso8601String(),
            ])->values(),
            'transfer' => ['available' => count($transferTables) > 0, 'current_table_id' => (int) ($sale->table_id ?? 0), 'tables' => $transferTables],
        ];
    }

    private function restaurantSale(int $saleId): Sale
    {
        $sale = Sale::with('payments')->findOrFail($saleId);
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $sale->warehouse_id);
        $this->assertRestaurant($sale);
        return $sale;
    }

    private function assertRestaurant(Sale $sale): void
    {
        abort_unless($sale->pos_workflow === 'restaurant', 404);
    }
}

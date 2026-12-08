<?php

namespace App\Http\Controllers\SupportedApi;

use App\Http\Controllers\Controller;
use App\Models\{Account, GeneralSetting, Payment, Product, ProductPurchase, Product_Sale, Purchase, Sale, Supplier, Unit, Warehouse};
use App\Services\{PaymentAccountService, ReceivableReconciliationService, WarehouseAccessService};
use App\Services\Commands\MobileBusinessCommandService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Small, permission-filtered selectors and original line snapshots, never pricing authorities. */
final class MobileBusinessOptionsController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->tokenCan('mobile:read'), 403);
        $input = $request->validate([
            'kind' => 'required|in:purchase.create.v1,stock.transfer.v1,sale.collection.v1,purchase.payment.v1',
            'warehouse_id' => 'nullable|integer|min:1', 'q' => 'nullable|string|max:80',
        ]);
        $kind = $input['kind'];
        $access = app(WarehouseAccessService::class);
        $warehouseId = (int) ($input['warehouse_id'] ?? $access->warehouseId($actor));
        abort_unless($access->isGlobal($actor) || $access->hasValidWarehouseAssignment($actor), 403);
        abort_unless($actor->can(MobileBusinessCommandService::KINDS[$kind]), 403);
        if ($warehouseId) {
            abort_unless(Warehouse::whereKey($warehouseId)->where('is_active', true)->exists(), 422);
            $access->authorizeWarehouse($warehouseId, $actor);
        }
        $warehouses = Warehouse::withoutGlobalScope('authorized_warehouse')
            ->where('is_active', true)->when(!$access->isGlobal($actor), fn ($q) => $q->where('id', $actor->warehouse_id))
            ->orderBy('name')->get(['id','name']);
        $result = ['warehouses' => $warehouses];
        if (in_array($kind, ['purchase.create.v1','stock.transfer.v1'], true)) {
            $q = trim((string) ($input['q'] ?? ''));
            $products = Product::query()->where('is_active', true)->where('type', 'standard')
                ->where('is_variant', false)->where('is_batch', false)->where('is_imei', false)
                ->where(fn ($builder) => $builder->whereNull('is_recipe')->orWhere('is_recipe', false))
                ->when($q !== '', fn ($builder) => $builder->where(fn ($inner) => $inner
                    ->where('name','like','%'.addcslashes($q,'%_\\').'%')
                    ->orWhere('code','like','%'.addcslashes($q,'%_\\').'%')))
                ->orderBy('name')->limit(50)->get(['id','name','code','unit_id','purchase_unit_id']);
            $result['products'] = $products->map(function ($product) use ($warehouseId) {
                $unit = Unit::find($product->unit_id);
                $purchaseUnit = Unit::find($product->purchase_unit_id ?: $product->unit_id);
                return ['id' => (int) $product->id, 'name' => $product->name,
                    'code' => $product->code, 'unit' => $unit?->unit_name, 'purchase_unit' => $purchaseUnit?->unit_name,
                    'snapshot_qty' => $warehouseId ? DB::table('product_warehouse')->where('warehouse_id', $warehouseId)
                        ->where('product_id', $product->id)->sum('qty') : null];
            })->values();
            if ($kind === 'purchase.create.v1') {
                $result['suppliers'] = Supplier::where('is_active', true)->orderBy('name')
                    ->limit(100)->get(['id','name']);
            }
        } else {
            $paymentAccounts = app(PaymentAccountService::class);
            // Customer receipts and supplier disbursements have different core
            // account eligibility rules. Offer only what the write API accepts.
            $accounts = ($kind === 'purchase.payment.v1'
                ? $paymentAccounts->validSupplierPaymentSourceAccounts()
                : $paymentAccounts->validOperationalAccounts()->filter(fn ($a) => (bool) $a->is_payment)->values())
                ->when(!$access->isGlobal($actor), fn ($items) => $items->where('id', $actor->account_id));
            $result['accounts'] = $accounts->map(fn ($account) => ['id' => (int) $account->id,
                'name' => (string) $account->name])->values();
        }
        return response()->json(['data' => $result])->header('Cache-Control', 'no-store, private');
    }

    public function document(Request $request, string $type, int $id)
    {
        $actor = $request->user();
        abort_unless($actor->tokenCan('mobile:read') && in_array($type, ['sales','purchases'], true), 403);
        $model = $type === 'sales' ? Sale::class : Purchase::class;
        $permission = $type === 'sales' ? 'sales-index' : 'purchases-index';
        $action = $type === 'sales' ? 'returns-add' : 'purchase-return-add';
        $payment = $type === 'sales' ? 'sale-payment-add' : 'purchase-payment-add';
        abort_unless($actor->can($permission) || $actor->can($action) || $actor->can($payment), 403);
        $access = app(WarehouseAccessService::class);
        abort_unless($access->isGlobal($actor) || $access->hasValidWarehouseAssignment($actor), 403);
        $document = $model::findOrFail($id);
        $access->authorizeWarehouse((int) $document->warehouse_id, $actor);
        $gstEnabled = (bool) GeneralSetting::latest()->value('is_india_gst_enabled');
        $simpleDocument = $type === 'sales'
            ? in_array((int) $document->sale_status, [1, 4], true)
                && !$document->voided_at && $document->pos_workflow !== 'restaurant'
                && !app(\App\Services\ZatcaIntegrationService::class)->isPhase2Configured()
                && abs((float) ($document->order_discount ?? 0)) < 0.000001
                && abs((float) ($document->order_tax ?? 0)) < 0.000001
                && abs((float) ($document->coupon_discount ?? 0)) < 0.000001
            : !$document->import_batch_id
                && abs((float) ($document->order_discount ?? 0)) < 0.000001
                && abs((float) ($document->order_tax ?? 0)) < 0.000001
                && abs((float) ($document->shipping_cost ?? 0)) < 0.000001;
        $simpleDocument = $simpleDocument && !$gstEnabled;
        // A purchase's payable is not simply grand_total minus the header's
        // paid_amount: outgoing payments and supplier return credits both count.
        $payableSnapshot = null;
        if ($type === 'purchases') {
            $summary = app(\App\Services\ReturnFinancialSummaryService::class)->forPurchase($document);
            $returnCredit = max(0.0, (float) ($summary['return_due_offset'] ?? 0));
            $outgoingPayments = (float) Payment::where('purchase_id', $document->id)
                ->whereNull('return_id')->whereNull('purchase_return_id')->sum('amount');
            $payableSnapshot = (string) max(0.0, round(
                (float) $document->grand_total - $returnCredit - $outgoingPayments, 4));
        }
        $result = [
            'id' => (int) $document->id, 'reference' => (string) $document->reference_no,
            'mobile_return_supported' => $simpleDocument,
            'mobile_return_note' => $simpleDocument ? null
                : 'This document requires the full SalePro web return workflow.',
            'warehouse_id' => (int) $document->warehouse_id,
            'grand_total' => (string) $document->grand_total,
            'paid_amount' => (string) $document->paid_amount,
            'due_snapshot' => $type === 'sales'
                ? (string) app(ReceivableReconciliationService::class)->invoiceDue($document->id)
                : $payableSnapshot,
            'lines' => [],
            'note' => 'Line quantities and due are snapshots; server revalidates on submission.',
        ];
        if ($actor->can($action)) {
            $rows = $type === 'sales'
                ? Product_Sale::where('sale_id', $document->id)->orderBy('id')->limit(100)->get()
                : ProductPurchase::where('purchase_id', $document->id)->orderBy('id')->limit(100)->get();
            $result['lines'] = $rows->map(function ($line) use ($type, $simpleDocument) {
                $product = Product::find($line->product_id);
                $exchanged = $type === 'sales'
                    ? app(\App\Services\SaleReturnQuantityService::class)->exchangedQuantity($line) : 0.0;
                $remaining = max(0.0, (float) $line->qty - (float) ($line->return_qty ?? 0) - $exchanged);
                $plainProduct = $product && $product->type === 'standard'
                    && !$product->is_variant && !$product->is_batch && !$product->is_imei && !$product->is_recipe;
                return ['line_id' => (int) $line->id, 'product_id' => (int) $line->product_id,
                    'product_name' => $product?->name,
                    'original_qty' => (string) $line->qty, 'already_returned' => (string) ($line->return_qty ?? 0),
                    'already_exchanged' => (string) $exchanged,
                    'available_snapshot' => number_format($remaining, 4, '.', ''),
                    'supported' => $simpleDocument && $remaining > 0.000001 && $plainProduct
                        && !$line->variant_id && !$line->product_batch_id && !$line->imei_number,
                ];
            })->values();
        }
        return response()->json(['data' => $result])->header('Cache-Control', 'no-store, private');
    }
}

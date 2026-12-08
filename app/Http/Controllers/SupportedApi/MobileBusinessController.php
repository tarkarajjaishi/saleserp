<?php

namespace App\Http\Controllers\SupportedApi;

use App\Http\Controllers\Controller;
use App\Models\{Customer, Supplier, Sale, Purchase, Returns, ReturnPurchase, Product_Warehouse, Payment, Warehouse, Adjustment, Transfer};
use App\Services\{WarehouseAccessService, ReceivableReconciliationService, ReturnFinancialSummaryService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** W3 read-only typed mobile API. No mutations, generic table names, or record IDs chosen by the caller. */
final class MobileBusinessController extends Controller
{
    private const PERMISSIONS = [
        'customers' => 'customers-index', 'suppliers' => 'suppliers-index',
        'sales' => 'sales-index', 'purchases' => 'purchases-index',
        'sale_returns' => 'returns-index', 'purchase_returns' => 'purchase-return-index',
        'stock' => 'products-index', 'payments' => 'sale-payment-index',
        'adjustments' => 'adjustment', 'transfers' => 'transfers-index',
    ];

    public function records(Request $request, WarehouseAccessService $access)
    {
        $actor = $request->user();
        abort_unless($actor && $actor->tokenCan('mobile:read'), 403);
        $input = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::PERMISSIONS))],
            'warehouse_id' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:1000',
        ]);
        $type = $input['type'];
        abort_unless($actor->can(self::PERMISSIONS[$type]), 403);
        abort_unless($access->isGlobal($actor) || $access->hasValidWarehouseAssignment($actor), 403);
        $warehouseId = (int) ($input['warehouse_id'] ?? $access->warehouseId($actor));
        if ($warehouseId) {
            abort_unless(Warehouse::whereKey($warehouseId)->where('is_active', true)->exists(), 422);
            $access->authorizeWarehouse($warehouseId, $actor);
        }
        $search = trim((string) ($input['q'] ?? ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $query = match ($type) {
            'customers' => Customer::query()->where('is_active', true)->select('id', 'name', 'phone_number', 'company_name', 'email', 'address', 'city', 'customer_group_id'),
            'suppliers' => Supplier::query()->where('is_active', true)->select('id', 'name', 'phone_number', 'company_name', 'email', 'address', 'city'),
            'sales' => Sale::query()->select('id', 'reference_no', 'warehouse_id', 'customer_id', 'grand_total', 'paid_amount', 'payment_status', 'created_at')
                ->selectRaw('GREATEST(COALESCE(grand_total, 0) - COALESCE(paid_amount, 0), 0) as document_due'),
            'purchases' => Purchase::query()->select('id', 'reference_no', 'warehouse_id', 'supplier_id', 'grand_total', 'paid_amount', 'payment_status', 'created_at')
                ->selectRaw('GREATEST(COALESCE(grand_total, 0) - COALESCE(paid_amount, 0), 0) as document_due'),
            'sale_returns' => Returns::query()->select('id', 'reference_no', 'warehouse_id', 'sale_id', 'grand_total', 'created_at'),
            'purchase_returns' => ReturnPurchase::query()->select('id', 'reference_no', 'warehouse_id', 'purchase_id', 'grand_total', 'created_at'),
            'stock' => DB::table('product_warehouse as pw')->join('products as p', 'p.id', '=', 'pw.product_id')
                ->where('p.is_active', true)->select('pw.product_id as id', 'p.name', 'p.code', 'pw.warehouse_id', 'pw.variant_id', 'pw.product_batch_id', 'pw.qty'),
            'transfers' => Transfer::query()->select('id', 'reference_no', 'from_warehouse_id', 'to_warehouse_id', 'status', 'total_qty', 'created_at'),
            'adjustments' => Adjustment::query()->select('id', 'reference_no', 'warehouse_id', 'user_id', 'total_qty', 'note', 'created_at'),
            'payments' => Payment::query()->whereNotNull('sale_id')
                ->whereIn('sale_id', Sale::query()->select('id')->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId)))
                ->select('id', 'sale_id', 'amount', 'paying_method', 'payment_at', 'created_at'),
        };
        if ($warehouseId && $type === 'transfers') {
            $query->where(fn ($q) => $q->where('from_warehouse_id', $warehouseId)
                ->orWhere('to_warehouse_id', $warehouseId));
        } elseif ($warehouseId && !in_array($type, ['customers', 'suppliers', 'payments'], true)) {
            $query->where($type === 'stock' ? 'pw.warehouse_id' : 'warehouse_id', $warehouseId);
        }
        if ($search !== '') {
            if (in_array($type, ['customers', 'suppliers'], true)) {
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('phone_number', 'like', $like));
            } elseif ($type === 'stock') {
                $query->where(fn ($q) => $q->where('p.name', 'like', $like)->orWhere('p.code', 'like', $like));
            } elseif ($type !== 'payments') {
                $query->where('reference_no', 'like', $like);
            }
        }
        $data = $query->orderByDesc($type === 'stock' ? 'pw.id' : 'id')
            ->paginate(40, ['*'], 'page', (int) ($input['page'] ?? 1));
        // Header paid_amount and grand_total are not a reliable outstanding
        // balance after sale/purchase returns and payment reversals.
        // Replace the legacy SQL estimate with SalePro's authoritative ledger
        // reconciliation for this bounded page of 40 records.
        $items = $data->items();
        if ($type === 'sales') {
            $receivables = app(ReceivableReconciliationService::class);
            foreach ($items as $record) {
                $record->document_due = (string) $receivables->invoiceDue((int) $record->id);
            }
        } elseif ($type === 'purchases') {
            $summaries = app(ReturnFinancialSummaryService::class);
            foreach ($items as $record) {
                $credit = (string) max(0, (float) ($summaries->forPurchase($record)['return_due_offset'] ?? 0));
                $paid = (string) Payment::where('purchase_id', $record->id)
                    ->whereNull('return_id')->whereNull('purchase_return_id')->sum('amount');
                $due = bcsub(bcsub((string) $record->grand_total, $credit, 4), $paid, 4);
                $record->document_due = bccomp($due, '0', 4) > 0 ? $due : '0.0000';
            }
        }
        return response()->json(['data' => $items, 'pagination' => [
            'current_page' => $data->currentPage(), 'last_page' => $data->lastPage(),
            'total' => $data->total(),
        ]])->header('Cache-Control', 'no-store, private');
    }

    public function overview(Request $request, WarehouseAccessService $access)
    {
        $actor = $request->user();
        abort_unless($actor && $actor->tokenCan('mobile:read'), 403);
        abort_unless($access->isGlobal($actor) || $access->hasValidWarehouseAssignment($actor), 403);
        $input = $request->validate(['warehouse_id' => 'nullable|integer|min:1',
            'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $start = \Carbon\Carbon::createFromFormat('Y-m-d', $input['from'])->startOfDay();
        $end = \Carbon\Carbon::createFromFormat('Y-m-d', $input['to'])->endOfDay();
        abort_unless($start->diffInDays($end) <= 32, 422, 'Select a range of 31 days or less.');
        $warehouseId = (int) ($input['warehouse_id'] ?? $access->warehouseId($actor));
        if ($warehouseId) {
            abort_unless(Warehouse::whereKey($warehouseId)->where('is_active', true)->exists(), 422);
            $access->authorizeWarehouse($warehouseId, $actor);
        }
        $aggregate = function ($model) use ($start, $end, $warehouseId) {
            $query = $model::query()->whereBetween('created_at', [$start, $end]);
            if ($warehouseId) $query->where('warehouse_id', $warehouseId);
            return ['count' => (clone $query)->count(),
                'grand_total' => (string) $query->sum('grand_total')];
        };
        return response()->json(['data' => [
            'period' => ['from' => $input['from'], 'to' => $input['to']],
            'warehouse_id' => $warehouseId ?: null,
            'sales' => $actor->can('sales-index') ? $aggregate(Sale::class) : null,
            'purchases' => $actor->can('purchases-index') ? $aggregate(Purchase::class) : null,
            'sale_returns' => $actor->can('returns-index') ? $aggregate(Returns::class) : null,
            'purchase_returns' => $actor->can('purchase-return-index') ? $aggregate(ReturnPurchase::class) : null,
            'note' => 'Document totals only. Not a ledger, cash balance, or outstanding-due calculation.',
        ]])->header('Cache-Control', 'no-store, private');
    }
}

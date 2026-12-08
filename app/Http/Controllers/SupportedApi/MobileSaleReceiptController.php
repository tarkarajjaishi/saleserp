<?php

namespace App\Http\Controllers\SupportedApi;

use App\Http\Controllers\Controller;
use App\Models\{GeneralSetting, Payment, Product, Product_Sale, ProductVariant, Sale, Unit};
use App\Services\{ReceivableReconciliationService, WarehouseAccessService};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A server-confirmed, non-fiscal receipt for a committed SalePro sale.
 * Does not use the optional legacy Mobile API package or trust Flutter totals.
 */
final class MobileSaleReceiptController extends Controller
{
    public function show(Request $request, int $id, WarehouseAccessService $access)
    {
        $actor = $request->user();
        abort_unless($actor && $actor->tokenCan('sales:read') && $actor->is_active && !$actor->is_deleted, 403);
        abort_unless($access->isGlobal($actor) || $access->hasValidWarehouseAssignment($actor), 403);
        $sale = Sale::query()->with(['customer', 'biller', 'warehouse', 'currency', 'user'])
            ->whereKey($id)->firstOrFail();
        $access->authorizeWarehouse((int) $sale->warehouse_id, $actor);
        // Even a cashier without sales-index may reprint their own completed sale.
        abort_unless($actor->can('sales-index') ||
            ($actor->can('sales-add') && (int) $sale->user_id === (int) $actor->id), 403);
        abort_unless((int) $sale->sale_status === 1 && !$sale->voided_at, 409);

        $settings = GeneralSetting::latest()->first();
        // Never manufacture a fiscal QR, tax invoice or regulatory receipt. The
        // statutory invoice remains available through SalePro's web workflow.
        if ((bool) ($settings?->is_zatca ?? false) || (bool) ($settings?->is_india_gst_enabled ?? false)) {
            throw ValidationException::withMessages(['receipt' =>
                'This sale requires the full SalePro fiscal invoice workflow.']);
        }

        $lines = Product_Sale::where('sale_id', $sale->id)->orderBy('id')->limit(200)->get();
        $products = Product::whereIn('id', $lines->pluck('product_id')->filter()->all())->get(['id','name','code'])->keyBy('id');
        $units = Unit::whereIn('id', $lines->pluck('sale_unit_id')->filter()->all())->get(['id','unit_code'])->keyBy('id');
        $variants = ProductVariant::whereIn('product_id', $lines->pluck('product_id')->filter()->all())
            ->whereIn('variant_id', $lines->pluck('variant_id')->filter()->all())
            ->get(['product_id','variant_id','item_code'])->keyBy(fn ($v) => $v->product_id.':'.$v->variant_id);

        $items = $lines->map(function ($line) use ($products, $units, $variants) {
            $product = $products->get($line->product_id);
            $variant = $line->variant_id ? $variants->get($line->product_id.':'.$line->variant_id) : null;
            return [
                'name' => trim(($product?->name ?? 'Product #'.$line->product_id).
                    ($variant ? ' ('.$variant->item_code.')' : '')),
                'code' => $variant?->item_code ?? $product?->code ?? '',
                'qty' => (string) $line->qty,
                'unit' => $units->get($line->sale_unit_id)?->unit_code ?? '',
                'unit_price' => (string) $line->net_unit_price,
                'tax' => (string) ($line->tax ?? 0),
                'discount' => (string) ($line->discount ?? 0),
                'total' => (string) ($line->total ?? 0),
            ];
        })->values();

        $payments = $sale->payments()->orderBy('id')->get()->map(fn (Payment $p) => [
            'date' => $p->created_at?->toDateTimeString(),
            'method' => $p->paying_method,
            'amount' => (string) $p->amount,
            'change' => (string) ($p->change ?? 0),
        ])->values();

        $due = app(ReceivableReconciliationService::class)->invoiceDue($sale->id);
        $data = [
            'receipt_status' => 'server_confirmed',
            'receipt_kind' => 'non_fiscal',
            'company' => [
                'name' => $settings?->company_name ?: 'Business',
                'vat' => (string) ($settings?->vat_registration_number ?? ''),
                'address' => $sale->biller?->address ?? '',
                'phone' => $sale->biller?->phone_number ?? '',
            ],
            'sale' => [
                'id' => (int) $sale->id,
                'reference_no' => (string) $sale->reference_no,
                'date' => $sale->created_at?->toDateTimeString(),
                'status' => 'Completed',
                'payment_status' => (string) $sale->payment_status,
                'currency_code' => $sale->currency?->code ?? '',
                'qr_code' => null,
                'number_in_words' => null,
                'bill_by' => $sale->user?->name ?? '',
            ],
            'customer' => [
                'name' => $sale->customer?->name ?? 'Walk-in Customer',
                'phone' => $sale->customer?->phone_number ?? '',
                'address' => $sale->customer?->address ?? '',
            ],
            'items' => $items,
            'totals' => [
                'total_qty' => (string) $sale->total_qty,
                'total_item' => (int) $sale->item,
                'subtotal' => (string) $sale->total_price,
                'total_shipping' => (string) ($sale->shipping_cost ?? 0),
                'total_tax' => bcadd((string) ($sale->total_tax ?? 0), (string) ($sale->order_tax ?? 0), 4),
                'total_discount' => bcadd((string) ($sale->total_discount ?? 0),
                    bcadd((string) ($sale->order_discount ?? 0), (string) ($sale->coupon_discount ?? 0), 4), 4),
                'grand_total' => (string) $sale->grand_total,
                'paid_amount' => (string) $sale->paid_amount,
                'due_amount' => (string) $due,
                'change_return' => (string) $sale->payments()->sum('change'),
            ],
            'payments' => $payments,
            'warehouse_name' => $sale->warehouse?->name ?? '',
            'footer' => $sale->warehouse?->address ?? '',
        ];
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}

<?php

namespace App\Services;

use App\Models\{Customer, Sale, Purchase, Returns, ReturnPurchase, Payment};
use Illuminate\Support\Facades\DB;

/** The existing activity ledger, with its running balance calculated before paging/filtering. */
final class PartnerLedgerQuery
{
    public function query(string $kind, int $id)
    {
        $customer = $kind === 'customer';
        $transactions = $customer ? Sale::where('customer_id', $id) : Purchase::where('supplier_id', $id);
        $transactions->whereNull('deleted_at');
        $opening = null;
        if ($customer) {
            $contact = Customer::findOrFail($id);
            $opening = (clone $transactions)->whereNull('voided_at')
                ->whereRaw("LOWER(COALESCE(sale_type, '')) = 'opening balance'")->orderBy('id')->first();
            $transactions->where('sale_status', '!=', ReceivableReconciliationService::DRAFT_STATUS)
                ->whereNull('voided_at')->where(fn ($q) => $q->whereNull('accounting_status')->orWhereNotIn('accounting_status', ['reversed', 'voided']))
                ->where(fn ($q) => $q->whereNull('sale_type')->orWhereRaw("LOWER(sale_type) <> 'opening balance'"));
        }
        $sourceIds = (clone $transactions)->select('id');
        $type = $customer ? "COALESCE(sale_type, 'Sale')" : "COALESCE(purchase_type, 'Purchase')";
        $rows = (clone $transactions)->selectRaw("id, created_at as date, $type as type, reference_no as reference, grand_total as debit, 0 as credit, 2 as priority, 1 as source")->toBase();
        if ($customer && ($opening || (!app(WarehouseAccessService::class)->isRestricted() && (float)$contact->opening_balance != 0))) {
            $rows->unionAll(DB::query()->selectRaw('? as id, ? as date, ? as type, ? as reference, ? as debit, 0 as credit, 1 as priority, 0 as source', [
                $opening?->id ?? 0, (string)($opening?->created_at ?? $contact->created_at), 'Opening balance',
                $opening?->reference_no ?: 'Opening Balance', $opening?->grand_total ?? $contact->opening_balance,
            ]));
        }
        $fk = $customer ? 'sale_id' : 'purchase_id';
        $payments = Payment::where(function ($q) use ($fk, $sourceIds, $opening) {
            $q->whereIn($fk, $sourceIds);
            if ($opening) $q->orWhere($fk, $opening->id);
        })->whereNull('return_id');
        if ($customer) $payments->where(fn ($q) => $q->whereNull('accounting_status')->orWhereNotIn('accounting_status', ['reversed', 'voided']));
        else $payments->whereNull('purchase_return_id');
        $rows->unionAll($payments->selectRaw("id, created_at as date, 'Payment' as type, COALESCE(payment_reference, '-') as reference, 0 as debit, amount as credit, 4 as priority, 2 as source")->toBase());

        $returns = $customer ? Returns::where('customer_id', $id) : ReturnPurchase::where('supplier_id', $id);
        $table = $customer ? 'returns' : 'return_purchases';
        if ($customer) $returns->where(fn ($q) => $q->whereNull('accounting_status')->orWhereNotIn('accounting_status', ['reversed', 'voided']));
        $refundFk = $customer ? 'return_id' : 'purchase_return_id';
        $refund = "(SELECT SUM(amount) FROM payments WHERE payments.$refundFk = $table.id".($customer ? ' AND sale_id IS NOT NULL' : '').')';
        $returnType = $customer ? 'Sale Return' : 'Purchase Return';
        // Match display_grand_total, including its fallback when refunds sum to zero.
        $rows->unionAll($returns->selectRaw("id, created_at as date, '$returnType' as type, reference_no as reference, 0 as debit, CASE WHEN $refund > 0 THEN $refund ELSE grand_total END as credit, 3 as priority, 3 as source")->toBase());
        $order = $customer ? 'date, priority, source, id' : 'source, id';
        $balanced = DB::query()->fromSub($rows, 'entries')->selectRaw("*, ROUND(SUM(debit - credit) OVER (ORDER BY $order ROWS UNBOUNDED PRECEDING), 2) as balance");
        $query = DB::query()->fromSub($balanced, 'ledger');
        foreach (self::order($kind) as $column) $query->orderByDesc($column);
        return $query;
    }

    public static function order(string $kind): array
    {
        return $kind === 'customer' ? ['date', 'priority', 'source', 'id'] : ['source', 'id'];
    }
}

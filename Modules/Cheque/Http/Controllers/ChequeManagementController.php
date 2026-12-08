<?php

namespace Modules\Cheque\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ChequeStatusHistory;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentWithCheque;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\AccountingSourceLifecycleService;
use App\Services\PaymentService;
use App\Services\SalePaymentIntegrity;
use App\Services\WarehouseAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class ChequeManagementController extends Controller
{
    public function dashboard()
    {
        abort_unless($this->canView('received') || $this->canView('issued'), 403);

        $summary = [];
        $upcoming = collect();
        $overdue = collect();
        $recent = collect();
        foreach (['received', 'issued'] as $direction) {
            if (!$this->canView($direction)) {
                continue;
            }

            $summary[$direction] = $this->scopedCheques($direction)
                ->join('payments', 'payments.id', '=', 'payment_with_cheque.payment_id')
                ->selectRaw('payment_with_cheque.status, COUNT(*) AS cheque_count, COALESCE(SUM(COALESCE(payment_with_cheque.original_amount, payments.amount)), 0) AS total_amount')
                ->groupBy('payment_with_cheque.status')
                ->get()->keyBy('status');

            $upcoming = $upcoming->merge($this->scopedCheques($direction)
                ->whereNotNull('due_date')
                ->whereBetween('due_date', [today()->toDateString(), today()->addDays(30)->toDateString()])
                ->whereNotIn('status', ['cleared', 'bounced', 'cancelled'])
                ->with($this->relations($direction))
                ->get());

            $overdue = $overdue->merge($this->scopedCheques($direction)
                ->whereNotNull('due_date')->whereDate('due_date', '<', today())
                ->whereNotIn('status', ['cleared', 'bounced', 'cancelled'])
                ->with($this->relations($direction))
                ->orderBy('due_date')->limit(10)->get());

            $recent = $recent->merge(ChequeStatusHistory::query()
                ->whereHas('cheque', fn (Builder $query) => $query->whereIn('payment_with_cheque.id', $this->scopedCheques($direction)->select('payment_with_cheque.id')))
                ->with(['user:id,name', 'cheque.payment.sale.customer', 'cheque.payment.purchase.supplier'])
                ->latest('id')->limit(8)->get());
        }

        $upcoming = $upcoming->sortBy('due_date')->values();
        $overdue = $overdue->sortBy('due_date')->values();
        $recent = $recent->sortByDesc('id')->take(8)->values();
        $periods = [
            'Today' => [today(), today()],
            'Tomorrow' => [today()->addDay(), today()->addDay()],
            'Next 7 Days' => [today(), today()->addDays(6)],
            'Next 30 Days' => [today(), today()->addDays(29)],
        ];
        $dueSummary = [];
        foreach ($periods as $label => [$start, $end]) {
            $items = $upcoming->filter(fn (PaymentWithCheque $cheque) => $cheque->due_date->betweenIncluded($start, $end));
            $incoming = $items->filter(fn (PaymentWithCheque $cheque) => $cheque->payment->sale_id)->sum(fn (PaymentWithCheque $cheque) => $cheque->payment->amount);
            $outgoing = $items->filter(fn (PaymentWithCheque $cheque) => $cheque->payment->purchase_id)->sum(fn (PaymentWithCheque $cheque) => $cheque->payment->amount);
            $dueSummary[$label] = ['count' => $items->count(), 'amount' => $incoming + $outgoing,
                'incoming' => $incoming, 'outgoing' => $outgoing];
        }

        return view('cheque::dashboard', compact('summary', 'upcoming', 'overdue', 'recent', 'dueSummary'));
    }

    public function listing(Request $request, string $direction)
    {
        $this->authorizeDirection($direction);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(PaymentWithCheque::STATUSES))],
            'party_id' => ['nullable', 'integer', 'min:1'],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'cheque_no' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'date_type' => ['nullable', Rule::in(['payment', 'due'])],
        ]);
        $filters['start_date'] = $filters['start_date'] ?? today()->subYear()->toDateString();
        $filters['end_date'] = $filters['end_date'] ?? today()->toDateString();
        $filters['date_type'] = $filters['date_type'] ?? 'payment';

        $query = $this->scopedCheques($direction)->with(array_merge($this->relations($direction), ['statusHistory.user:id,name']));
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['party_id'])) {
            $relation = $direction === 'received' ? 'payment.sale' : 'payment.purchase';
            $column = $direction === 'received' ? 'customer_id' : 'supplier_id';
            $query->whereHas($relation, fn (Builder $q) => $q->where($column, $filters['party_id']));
        }
        if (!empty($filters['assigned_to'])) {
            $query->where('assigned_to', $filters['assigned_to']);
        }
        if (!empty($filters['cheque_no'])) {
            $query->where('cheque_no', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $filters['cheque_no']) . '%');
        }
        if ($filters['date_type'] === 'payment') {
            $query->whereHas('payment', fn (Builder $q) => $q
                ->where(function (Builder $dates) use ($filters) {
                    $dates->whereBetween('payment_at', [$filters['start_date'] . ' 00:00:00', $filters['end_date'] . ' 23:59:59'])
                        ->orWhere(fn (Builder $legacy) => $legacy->whereNull('payment_at')
                            ->whereBetween('created_at', [$filters['start_date'] . ' 00:00:00', $filters['end_date'] . ' 23:59:59']));
                }));
        } else {
            $query->whereDate('due_date', '>=', $filters['start_date'])
                ->whereDate('due_date', '<=', $filters['end_date']);
        }

        $cheques = $query->orderByDesc('id')->paginate(25)->withQueryString();
        $parentTable = $direction === 'received' ? 'sales' : 'purchases';
        $partyColumn = $direction === 'received' ? 'customer_id' : 'supplier_id';
        $parentIdColumn = $direction === 'received' ? 'sale_id' : 'purchase_id';
        $partyIds = $this->scopedCheques($direction)->join('payments as cheque_payments', 'cheque_payments.id', '=', 'payment_with_cheque.payment_id')
            ->join($parentTable, "$parentTable.id", '=', "cheque_payments.$parentIdColumn")
            ->select("$parentTable.$partyColumn");
        $parties = $direction === 'received'
            ? \App\Models\Customer::query()->whereIn('id', $partyIds)->orderBy('name')->get(['id', 'name'])
            : \App\Models\Supplier::query()->whereIn('id', $partyIds)->orderBy('name')->get(['id', 'name']);
        $warehouseAccess = app(WarehouseAccessService::class);
        $globalRoleIds = \Spatie\Permission\Models\Role::query()
            ->whereHas('permissions', fn (Builder $permissions) => $permissions->where('name', 'all-warehouses'))
            ->pluck('id')->all();
        $users = User::query()->where('is_active', true)->where('is_deleted', false)
            ->when($warehouseAccess->isRestricted(), function (Builder $query) use ($warehouseAccess, $globalRoleIds) {
                $query->where(function (Builder $users) use ($warehouseAccess, $globalRoleIds) {
                    $users->where('warehouse_id', $warehouseAccess->warehouseId())
                        ->orWhereIn('role_id', array_merge([1, 2], $globalRoleIds));
                });
            })->orderBy('name')->get(['id', 'name', 'role_id', 'warehouse_id']);
        $starting_date = $filters['start_date'];
        $ending_date = $filters['end_date'];

        return view('cheque::list', compact('direction', 'cheques', 'filters', 'parties', 'users', 'starting_date', 'ending_date'));
    }

    public function updateDetails(Request $request, string $direction, int $cheque)
    {
        $this->authorizeDirection($direction, true);
        $data = $request->validate([
            'cheque_no' => ['required', 'string', 'max:255'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($direction, $cheque, $data) {
            $record = $this->scopedCheques($direction)->whereKey($cheque)->lockForUpdate()->firstOrFail();
            if (in_array($record->status, ['bounced', 'cancelled'], true)) {
                throw ValidationException::withMessages(['cheque_no' => 'A reversed cheque cannot be edited.']);
            }
            $record->update($data);
        });

        return back()->with('message', 'Cheque updated successfully.');
    }

    public function updateAssignee(Request $request, string $direction, int $cheque)
    {
        $this->authorizeDirection($direction, true);
        $data = $request->validate([
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)->where('is_deleted', false)],
        ]);

        DB::transaction(function () use ($direction, $cheque, $data) {
            $record = $this->scopedCheques($direction)->with('payment.sale', 'payment.purchase')
                ->whereKey($cheque)->lockForUpdate()->firstOrFail();
            $assigneeId = $data['assigned_to'] ?? null;
            if ($assigneeId) {
                $assignee = User::findOrFail($assigneeId);
                $warehouseId = $direction === 'received'
                    ? $record->payment->sale->warehouse_id : $record->payment->purchase->warehouse_id;
                abort_unless(app(WarehouseAccessService::class)->isGlobal($assignee)
                    || (int) $assignee->warehouse_id === (int) $warehouseId, 422, 'Assignee cannot access this warehouse.');
            }
            $record->assigned_to = $assigneeId;
            $record->save();
        });

        return back()->with('message', 'Cheque assignee updated successfully.');
    }

    public function updateStatus(Request $request, string $direction, int $cheque)
    {
        $this->authorizeDirection($direction, true);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(PaymentWithCheque::STATUSES))],
            'note' => ['nullable', 'string', 'max:2000'],
            'bounce_reason' => ['nullable', 'required_if:status,bounced', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($direction, $cheque, $data) {
            $record = $this->scopedCheques($direction)->with('payment')->whereKey($cheque)->firstOrFail();
            $payment = $record->payment;
            if ($direction === 'received') {
                $parent = app(SalePaymentIntegrity::class)->lockSale((int) $payment->sale_id);
            } else {
                $parent = Purchase::whereKey($payment->purchase_id)->lockForUpdate()->firstOrFail();
                app(WarehouseAccessService::class)->authorizeWarehouse((int) $parent->warehouse_id);
            }
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $record = $this->scopedCheques($direction)->whereKey($cheque)->lockForUpdate()->firstOrFail();
            if ($record->status === $data['status']) {
                return;
            }
            if (in_array($record->status, ['bounced', 'cancelled'], true)) {
                throw ValidationException::withMessages(['status' => 'A reversed cheque cannot be reactivated. Record a new payment for a replacement cheque.']);
            }
            if ($record->status === 'cleared' && $data['status'] !== 'bounced') {
                throw ValidationException::withMessages(['status' => 'A cleared cheque can only be marked Bounced / Returned after a bank return.']);
            }
            if (in_array($data['status'], ['bounced', 'cancelled'], true)) {
                if ((float) $payment->amount <= 0 || in_array($payment->accounting_status, ['reversed', 'voided'], true)) {
                    throw ValidationException::withMessages(['status' => 'This cheque payment is already financially reversed.']);
                }
                if ($payment->pending_collection_id) {
                    throw ValidationException::withMessages(['status' => 'Reverse this payment through the collection approval queue.']);
                }
                if ($direction === 'received') {
                    app(\App\Services\ExchangeSettlementMutationGuard::class)->assertIndependentPaymentMutationAllowed($payment);
                }
                $originalJournal = JournalEntry::where('source_type', Payment::class)
                    ->where('source_id', $payment->id)
                    ->when(Schema::hasColumn('journal_entries', 'related_journal_entry_id'),
                        fn (Builder $query) => $query->whereNull('related_journal_entry_id'))
                    ->latest('id')->first();
                $result = app(AccountingService::class)->reverseTransaction(Payment::class, $payment->id, '_reversed');
                if (!$result->success) {
                    throw ValidationException::withMessages(['status' => $result->error ?: 'Cheque payment accounting reversal failed.']);
                }
                if ($originalJournal && $result->journalEntry && Schema::hasTable('accounting_source_lifecycle_events')) {
                    app(AccountingSourceLifecycleService::class)->record(Payment::class, $payment->id,
                        'reversed', 'completed', $originalJournal, $result->journalEntry,
                        $direction === 'received' ? \App\Models\Sale::class : Purchase::class,
                        (int) $parent->id, auth()->id());
                }
                $record->original_amount = $payment->amount;
                // Keep the payment and cheque for audit, while excluding the reversed amount from existing totals and reports.
                DB::table('payments')->where('id', $payment->id)->update([
                    'amount' => 0, 'accounting_status' => 'reversed', 'updated_at' => now(),
                ]);
                if ($direction === 'received') {
                    if ($payment->installment_id) {
                        \App\Models\Installment::whereKey($payment->installment_id)->lockForUpdate()->update(['status' => 'pending']);
                    }
                    app(SalePaymentIntegrity::class)->refreshTotals($parent);
                } else {
                    app(PaymentService::class)->syncPurchaseState($parent);
                }
            }
            ChequeStatusHistory::create([
                'payment_with_cheque_id' => $record->id,
                'from_status' => $record->status,
                'to_status' => $data['status'],
                'note' => $data['note'] ?? null,
                'bounce_reason' => $data['status'] === 'bounced' ? ($data['bounce_reason'] ?? null) : null,
                'user_id' => auth()->id(),
            ]);
            $record->status = $data['status'];
            if ($data['status'] === 'cleared') {
                $record->cleared_at = now();
            }
            $record->bounce_reason = $data['status'] === 'bounced' ? ($data['bounce_reason'] ?? null) : null;
            $record->save();
        });

        return back()->with('message', 'Cheque status updated successfully.');
    }

    private function scopedCheques(string $direction): Builder
    {
        $relation = $direction === 'received' ? 'sale' : 'purchase';
        $returnColumn = $direction === 'received' ? 'return_id' : 'purchase_return_id';
        return PaymentWithCheque::query()->whereHas('payment', function (Builder $payment) use ($relation, $returnColumn) {
            $payment->where('paying_method', 'Cheque')->whereNull($returnColumn)
                ->whereHas($relation, fn (Builder $parent) => app(WarehouseAccessService::class)->scope($parent));
        });
    }

    private function relations(string $direction): array
    {
        return $direction === 'received'
            ? ['payment.sale.customer', 'payment.user:id,name', 'assignee:id,name']
            : ['payment.purchase.supplier', 'payment.user:id,name', 'assignee:id,name'];
    }

    private function canView(string $direction): bool
    {
        return auth()->user()->can($direction === 'received' ? 'sale-payment-index' : 'purchases-index');
    }

    private function authorizeDirection(string $direction, bool $edit = false): void
    {
        abort_unless(in_array($direction, ['received', 'issued'], true), 404);
        abort_unless(auth()->user()->can($edit
            ? ($direction === 'received' ? 'sale-payment-edit' : 'purchase-payment-edit')
            : ($direction === 'received' ? 'sale-payment-index' : 'purchases-index')), 403);
    }
}

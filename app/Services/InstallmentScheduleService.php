<?php

namespace App\Services;

use App\Models\InstallmentPlan;
use App\Models\Payment;
use App\Models\Sale;

class InstallmentScheduleService
{
    /**
     * Reconcile schedule state from authoritative sale/payment evidence.
     * A settled invoice completes every installment. Otherwise only installments
     * backed by an active, explicitly linked payment remain completed.
     */
    public function reconcileSale(Sale $sale): void
    {
        $plan = InstallmentPlan::where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->lockForUpdate()
            ->first();

        if (!$plan) {
            return;
        }

        $installments = $plan->installments()->orderBy('id')->lockForUpdate()->get();
        if ($installments->isEmpty()) {
            return;
        }

        $receivables = app(ReceivableReconciliationService::class);
        $due = $receivables->receivableSalesQuery()
            ->where('sales.id', $sale->id)
            ->selectRaw($receivables->dueExpression().' AS due')
            ->value('due');

        if ($due !== null && (float) $due <= 0.0001) {
            $plan->installments()->where('status', '!=', 'completed')->update(['status' => 'completed']);
            return;
        }

        $paidByInstallment = Payment::where('sale_id', $sale->id)
            ->whereNotNull('installment_id')
            ->where(function ($query) {
                $query->whereNull('accounting_status')
                    ->orWhereNotIn('accounting_status', ['reversed', 'voided']);
            })
            ->groupBy('installment_id')
            ->selectRaw('installment_id, SUM(amount) AS applied_amount')
            ->pluck('applied_amount', 'installment_id');

        foreach ($installments as $installment) {
            $applied = (float) ($paidByInstallment[(int) $installment->id] ?? 0);
            $expected = $applied + 0.0001 >= (float) $installment->amount
                ? 'completed'
                : 'pending';
            if ($installment->status !== $expected) {
                $installment->status = $expected;
                $installment->saveQuietly();
            }
        }
    }
}

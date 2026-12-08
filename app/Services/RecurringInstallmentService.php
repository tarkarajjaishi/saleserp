<?php

namespace App\Services;

use App\Models\InstallmentPlan;
use App\Enums\CustomerTypeEnum;
use App\Models\RecurringInvoice;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class RecurringInstallmentService
{
    /** Store calendar-month and residual-day offsets so leap years retain intended due dates. */
    public function replaceRules(RecurringInvoice $template, array $rows, CarbonImmutable $firstDate, string $estimatedAmount): void
    {
        $template->installmentRules()->delete();
        if (!$rows) return;
        if (count($rows) < 2 || count($rows) > 24) {
            throw ValidationException::withMessages(['installments' => 'Choose between two and 24 installments.']);
        }
        $previous = null;
        $rules = [];
        foreach (array_values($rows) as $index => $row) {
            $due = CarbonImmutable::createFromFormat('!Y-m-d', (string) $row['due_date']);
            if ($due->lessThan($firstDate) || $due->greaterThan($firstDate->addYears(10))
                || ($previous && $due->lessThanOrEqualTo($previous))) {
                throw ValidationException::withMessages(["installments.$index.due_date" => 'Installment dates must increase from the first invoice date, within ten years.']);
            }
            $previous = $due;
            $months = 0;
            while ($firstDate->addMonthsNoOverflow($months + 1)->lessThanOrEqualTo($due)) $months++;
            $days = (int) $firstDate->addMonthsNoOverflow($months)->diffInDays($due);
            $rules[] = [
                'sequence' => $index + 1, 'amount_type' => $row['amount_type'],
                'amount_value' => $row['amount_value'],
                'due_offset_months' => $months, 'due_offset_days' => $days,
            ];
        }
        $this->amounts($rules, $estimatedAmount);
        foreach ($rules as $rule) $template->installmentRules()->create($rule);
    }

    /** The existing installment tables and payment flow use two decimal currency amounts. */
    public function amounts(array $rules, string|float $invoiceAmount): array
    {
        $totalCents = (int) round((float) $invoiceAmount * 100);
        if ($totalCents < 1 || abs((float) $invoiceAmount - $totalCents / 100) > 0.00001) {
            throw ValidationException::withMessages(['installments' => 'Installments require an invoice total representable to two decimal places.']);
        }
        $rawTotal = 0.0;
        $amounts = [];
        foreach ($rules as $index => $rule) {
            $value = (float) $rule['amount_value'];
            if ($value <= 0 || !in_array($rule['amount_type'], ['amount', 'percent'], true)
                || ($rule['amount_type'] === 'percent' && $value > 100)
                || ($rule['amount_type'] === 'amount' && abs($value - round($value, 2)) > 0.00001)) {
                throw ValidationException::withMessages(["installments.$index.amount_value" => 'Use a positive amount in cents or a percentage up to 100.']);
            }
            $rawCents = $rule['amount_type'] === 'percent' ? $totalCents * $value / 100 : $value * 100;
            $rawTotal += $rawCents;
            $amounts[] = (int) round($rawCents);
        }
        if (abs($rawTotal - $totalCents) > 0.5) {
            throw ValidationException::withMessages(['installments' => 'Installment amounts and percentages must equal the invoice total.']);
        }
        $amounts[count($amounts) - 1] += $totalCents - array_sum($amounts);
        if (min($amounts) < 1) {
            throw ValidationException::withMessages(['installments' => 'Each installment must be at least one cent.']);
        }
        return array_map(static fn (int $cents) => number_format($cents / 100, 2, '.', ''), $amounts);
    }

    public function createPlan(Sale $sale, RecurringInvoice $template, CarbonImmutable $billingDate): ?InstallmentPlan
    {
        $rules = $template->installmentRules()->get();
        if ($rules->isEmpty()) return null;
        if (strtolower(trim((string) $sale->customer?->type)) === CustomerTypeEnum::WALKIN->value) {
            throw ValidationException::withMessages(['installments' => 'Installment sale is not permitted for a Walk-in Customer.']);
        }
        $amounts = $this->amounts($rules->toArray(), (string) $sale->grand_total);
        $total = number_format((float) $sale->grand_total, 2, '.', '');
        $plan = InstallmentPlan::create([
            'reference_type' => 'sale', 'reference_id' => $sale->id,
            'name' => 'Recurring ' . $template->reference_no . ' / ' . $billingDate->toDateString(),
            'price' => $total, 'additional_amount' => 0, 'total_amount' => $total,
            'down_payment' => 0, 'months' => $rules->count(),
        ]);
        foreach ($rules as $index => $rule) {
            $due = $this->dueDate($billingDate, $rule);
            $plan->installments()->create([
                'status' => 'pending', 'payment_date' => $due->setTime(12, 0)->toDateTimeString(),
                'scheduled_due_date' => $due->toDateString(), 'amount' => $amounts[$index],
            ]);
        }
        return $plan;
    }

    public function dueDate(CarbonImmutable $billingDate, object $rule): CarbonImmutable
    {
        return $billingDate->addMonthsNoOverflow((int) $rule->due_offset_months)->addDays((int) $rule->due_offset_days);
    }
}

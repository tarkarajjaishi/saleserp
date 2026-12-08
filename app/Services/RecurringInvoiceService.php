<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Currency;
use App\Models\RecurringInvoice;
use App\Models\RecurringInvoiceOccurrence;
use App\Models\User;
use App\Services\Domain\SaleDomainService;
use App\Services\Domain\TaxCalculationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class RecurringInvoiceService
{
    /** Anchor every month/year to the original day, including the 31st and February 29. */
    public function dateFor(RecurringInvoice $template, int $index): CarbonImmutable
    {
        $start = CarbonImmutable::parse($template->first_invoice_date ?: $template->start_date)->startOfDay();
        return $this->advanceDate($template, $start, $index);
    }

    public function servicePeriodDateFor(RecurringInvoice $template, int $index): CarbonImmutable
    {
        return $this->advanceDate($template, CarbonImmutable::parse($template->start_date)->startOfDay(), $index);
    }

    private function advanceDate(RecurringInvoice $template, CarbonImmutable $start, int $index): CarbonImmutable
    {
        $step = max(1, (int) $template->interval_count) * $index;
        return match ($template->frequency) {
            'daily' => $start->addDays($step),
            'weekly' => $start->addWeeks($step),
            'monthly', 'custom' => $start->addMonthsNoOverflow($step),
            'quarterly' => $start->addMonthsNoOverflow($step * 3),
            'semiannual' => $start->addMonthsNoOverflow($step * 6),
            'yearly' => $start->addYearsNoOverflow($step),
            default => throw new RuntimeException('Unsupported recurring frequency.'),
        };
    }

    public function nextEligibleDate(RecurringInvoice $template): ?CarbonImmutable
    {
        if ($template->max_occurrences !== null && $template->generated_count >= $template->max_occurrences) return null;
        $next = $this->dateFor($template, (int) $template->generated_count);
        if ($template->end_date && $next->greaterThan(CarbonImmutable::parse($template->end_date))) return null;
        return $next;
    }

    /** Runs at most $limit committed occurrences per command, including catch-up. */
    public function run(CarbonImmutable $today, int $limit = 25, bool $includeManual = false): array
    {
        if (config('database.connections.saleprosaas_landlord')
            && ((!function_exists('tenant') || !tenant()) || DB::getDefaultConnection() !== 'tenant')) {
            throw new RuntimeException('Recurring generation requires an initialized tenant database.');
        }
        $results = ['generated' => 0, 'failed' => 0];
        $query = RecurringInvoice::where('status', 'active')->whereDate('next_invoice_date', '<=', $today->toDateString())
            ->orderBy('next_invoice_date')->orderBy('id');
        if (!$includeManual) $query->where('automatic', true);
        foreach ($query->limit($limit)->pluck('id') as $id) {
            if ($results['generated'] + $results['failed'] >= $limit) break;
            // Cap catch-up per template so one long dormant schedule cannot monopolize cron.
            for ($i = 0; $i < 3 && $results['generated'] + $results['failed'] < $limit; $i++) {
                try {
                    $generated = $this->generateOne((int) $id, $today, $includeManual);
                } catch (Throwable $e) {
                    $results['failed']++;
                    $this->recordFailure((int) $id, $e);
                    break;
                }
                if (!$generated) {
                    try {
                        $finished = RecurringInvoice::find($id);
                        if ($finished?->status === 'completed') app(RecurringInvoiceNotificationService::class)->completed($finished);
                    } catch (Throwable $e) {
                        report($e);
                    }
                    break;
                }
                $results['generated']++;
                try {
                    app(RecurringInvoiceNotificationService::class)->generated($generated);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
        return $results;
    }

    public function generateDueForTemplate(int $id, CarbonImmutable $today, User $actor): ?RecurringInvoiceOccurrence
    {
        if (!$actor->can('recurring-control')) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Recurring control permission is required.');
        }
        try {
            $occurrence = $this->generateOne($id, $today, true, $actor, true);
        } catch (Throwable $e) {
            $this->recordFailure($id, $e);
            throw $e;
        }
        if ($occurrence) {
            try {
                app(RecurringInvoiceNotificationService::class)->generated($occurrence);
            } catch (Throwable $e) {
                report($e);
            }
        }
        return $occurrence;
    }

    public function generateOne(int $id, CarbonImmutable $today, bool $includeManual = false, ?User $manualActor = null, bool $manualOnly = false): ?RecurringInvoiceOccurrence
    {
        return DB::transaction(function () use ($id, $today, $includeManual, $manualActor, $manualOnly) {
            $template = RecurringInvoice::whereKey($id)->lockForUpdate()->first();
            if (!$template || $template->status !== 'active' || (!$template->automatic && !$includeManual)
                || ($manualOnly && $template->automatic)) return null;
            $billingDate = $this->nextEligibleDate($template);
            if (!$billingDate) {
                $template->update(['status' => 'completed', 'next_invoice_date' => null]);
                return null;
            }
            if ($billingDate->toDateString() > $today->toDateString()) return null;

            $occurrence = RecurringInvoiceOccurrence::firstOrNew([
                'recurring_invoice_id' => $template->id,
                'billing_date' => $billingDate->toDateString(),
            ]);
            if ($occurrence->sale_id) {
                throw new RuntimeException('A generated occurrence is out of sync with its template counter.');
            }
            $actor = $manualActor ? $this->authorizedActor($template, $manualActor) : $this->scheduledActor($template);
            $previous = Auth::user();
            try {
                Auth::setUser($actor);
                $sale = app(SaleDomainService::class)->createSale($this->salePayload($template, $billingDate), $actor, true);
                app(RecurringInstallmentService::class)->createPlan($sale, $template, $billingDate);
            } finally {
                $previous ? Auth::setUser($previous) : Auth::forgetUser();
            }

            $next = $this->dateFor($template, (int) $template->generated_count + 1);
            $occurrence->fill([
                'service_period_start' => $this->servicePeriodDateFor($template, (int) $template->generated_count)->toDateString(),
                'service_period_end' => $this->servicePeriodDateFor($template, (int) $template->generated_count + 1)->subDay()->toDateString(),
                'sale_id' => $sale->id,
                'generated_by' => $actor->id,
                'status' => 'generated',
                'error' => null,
            ])->save();
            $template->generated_count++;
            $eligible = $this->nextEligibleDate($template);
            $template->next_invoice_date = $eligible?->toDateString();
            if (!$eligible) $template->status = 'completed';
            $template->save();
            return $occurrence;
        }, 3);
    }

    public function salePayload(RecurringInvoice $template, CarbonImmutable $billingDate): array
    {
        $lines = $template->items()->with('product.tax')->get();
        if ($lines->isEmpty()) throw new RuntimeException('A recurring invoice requires a service item.');
        $lastInstallment = $template->installmentRules()->reorder('sequence', 'desc')->first();
        $dueDate = $lastInstallment
            ? app(RecurringInstallmentService::class)->dueDate($billingDate, $lastInstallment)
            : $billingDate->addDays((int) $template->due_days);
        $rate = $template->exchange_rate_mode === 'current'
            ? Currency::whereKey($template->currency_id)->where('is_active', true)->value('exchange_rate')
            : $template->exchange_rate;
        $baseId = (int) (\App\Models\GeneralSetting::latest('id')->value('currency') ?: 1);
        if ((int) $template->currency_id === $baseId) $rate = '1';
        if (!$rate) throw new RuntimeException('The recurring invoice currency has no current exchange rate.');
        $rate = app(TransactionExchangeRate::class)->validate($rate);
        $data = [
            'customer_id' => $template->customer_id,
            'warehouse_id' => $template->warehouse_id,
            'biller_id' => $template->biller_id,
            'currency_id' => $template->currency_id,
            'exchange_rate' => $rate,
            'sale_status' => 1,
            'created_at' => $billingDate->toDateString() . ' 12:00:00',
            'due_date' => $dueDate->toDateString(),
            'pay_term_no' => (int) $billingDate->diffInDays($dueDate),
            'pay_term_period' => 'days',
            'sale_note' => trim($template->description . "\n" . (string) $template->notes),
            'staff_note' => 'Recurring ' . $template->reference_no . ' / ' . $billingDate->toDateString(),
            'idempotency_key' => hash('sha256', 'recurring-invoice:' . $template->id . ':' . $billingDate->toDateString()),
            'order_discount' => 0,
            'shipping_cost' => 0,
            'item' => $lines->count(),
        ];
        $calculator = app(TaxCalculationService::class);
        $precision = max(2, min(4, (int) (\App\Models\GeneralSetting::latest()->value('decimal') ?: 2)));
        foreach ($lines as $line) {
            $product = $line->product;
            if (!$product || !$product->is_active || $product->type !== 'service' || $product->is_variant || $product->is_batch || $product->is_imei) {
                throw new RuntimeException('A recurring item is no longer an eligible service product.');
            }
            $rate = $product->tax?->is_active ? (float) $product->tax->rate : 0.0;
            $result = $calculator->calculateLineTax((float) $line->unit_price, (float) $line->quantity, $rate, (int) ($product->tax_method ?: 1), $precision, (float) $line->discount);
            foreach (['product_id' => $product->id, 'product_code' => $product->code, 'qty' => (string) $line->quantity,
                'sale_unit' => 'n/a', 'net_unit_price' => number_format($result['net_unit_price'], $precision, '.', ''), 'discount' => (string) $line->discount,
                'tax_rate' => number_format($rate, 4, '.', ''), 'tax' => number_format($result['tax'], $precision, '.', ''),
                'subtotal' => number_format($result['total'], $precision, '.', '')] as $key => $value) {
                $data[$key][] = $value;
            }
        }
        return $data;
    }

    private function scheduledActor(RecurringInvoice $template): User
    {
        // The original approver remains on the template. An active, authorized operator
        // performs each later sale, so staff departures do not abandon obligations.
        $candidates = User::where('is_active', true)
            ->where(fn ($query) => $query->whereNull('is_deleted')->orWhere('is_deleted', false))
            ->where('role_id', '!=', 5)
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $template->created_by])
            ->orderBy('role_id')->orderBy('id')->cursor();
        foreach ($candidates as $candidate) {
            try {
                return $this->authorizedActor($template, $candidate);
            } catch (\Illuminate\Auth\Access\AuthorizationException|\Symfony\Component\HttpKernel\Exception\HttpException|RuntimeException $e) {
                continue;
            }
        }
        throw new RuntimeException('No active user is authorized to generate recurring sales for this warehouse.');
    }

    private function authorizedActor(RecurringInvoice $template, User $actor): User
    {
        if (!$actor->is_active || $actor->is_deleted || !$actor->can('recurring-create') || !$actor->can('sales-add')
            || ((int) $actor->role_id !== 1 && !$actor->can('price_edit_in_sale'))) {
            throw new RuntimeException('The selected user is not authorized to issue recurring sales.');
        }
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $template->warehouse_id, $actor);
        return $actor;
    }

    private function recordFailure(int $id, Throwable $e): void
    {
        report($e);
        $template = RecurringInvoice::find($id);
        if (!$template || !$template->next_invoice_date) return;
        $occurrence = RecurringInvoiceOccurrence::firstOrNew([
            'recurring_invoice_id' => $id, 'billing_date' => $template->next_invoice_date->toDateString(),
        ]);
        if ($occurrence->sale_id) return;
        $occurrence->fill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)])->save();
        app(RecurringInvoiceNotificationService::class)->failed($occurrence);
    }
}

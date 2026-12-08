<?php

namespace App\Services;

use App\DTOs\NotificationEventData;
use App\Models\NotificationSetting;
use App\Models\RecurringInvoice;
use App\Models\RecurringInvoiceOccurrence;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class RecurringInvoiceNotificationService
{
    public function generated(RecurringInvoiceOccurrence $occurrence): void
    {
        $sale = $occurrence->sale;
        if (!$sale) return;
        $this->send('recurring_invoice_generated', $sale, 'generated_v1', (float) $sale->grand_total, $occurrence->billing_date->toDateString());
        $template = $occurrence->recurringInvoice;
        if ($template?->status === 'completed') $this->completed($template);
    }

    public function completed(RecurringInvoice $template): void
    {
        $this->safeDispatch(new NotificationEventData(
            event: 'recurring_invoice_completed', subjectType: RecurringInvoice::class, subjectId: (int) $template->id,
            eventVersion: 'completed_v1', reference: $template->reference_no,
            warehouseId: (int) $template->warehouse_id, date: now()->toDateString()
        ));
    }

    public function failed(RecurringInvoiceOccurrence $occurrence): void
    {
        $template = $occurrence->recurringInvoice;
        if (!$template) return;
        $this->safeDispatch(new NotificationEventData(
            event: 'recurring_invoice_failed', subjectType: RecurringInvoice::class, subjectId: (int) $template->id,
            eventVersion: 'failed_' . $occurrence->billing_date->toDateString(), reference: $template->reference_no,
            warehouseId: (int) $template->warehouse_id, date: $occurrence->billing_date->toDateString()
        ));
    }

    /** One notification per unpaid invoice and due/overdue milestone; bounded for shared-hosting cron. */
    public function dueAndOverdue(CarbonImmutable $today, int $limit = 200): array
    {
        if (config('database.connections.saleprosaas_landlord')
            && ((!function_exists('tenant') || !tenant()) || DB::getDefaultConnection() !== 'tenant')) {
            throw new RuntimeException('Recurring notifications require an initialized tenant database.');
        }
        $counts = ['due' => 0, 'overdue' => 0];
        foreach (['due' => '=', 'overdue' => '<'] as $kind => $operator) {
            $event = 'recurring_invoice_' . $kind;
            if (!$this->enabled($event)) continue;
            $rows = DB::table('recurring_invoice_occurrences as occurrence')
                ->join('sales as sale', 'sale.id', '=', 'occurrence.sale_id')
                ->where('occurrence.status', 'generated')->whereNull('sale.deleted_at')->whereNull('sale.voided_at')
                ->where('sale.due_date', $operator, $today->toDateString())
                ->whereNotExists(function ($query) use ($event) {
                    $query->selectRaw('1')->from('notification_deliveries as delivery')
                        ->whereColumn('delivery.subject_id', 'sale.id')
                        ->where('delivery.subject_type', Sale::class)->where('delivery.event', $event);
                })
                ->orderBy('sale.due_date')->orderBy('sale.id')->limit($limit)->pluck('sale.id');
            foreach ($rows as $saleId) {
                $sale = Sale::with('customer')->find($saleId);
                if (!$sale || !app(ReceivableReconciliationService::class)->canCollect($sale)) continue;
                $due = app(ReceivableReconciliationService::class)->invoiceDue((int) $saleId);
                if ($due <= 0.0001) continue;
                $this->send($event, $sale, $kind . '_v1', $due, $sale->due_date);
                $counts[$kind]++;
            }
        }
        return $counts;
    }

    private function send(string $event, Sale $sale, string $version, float $amount, string $date): void
    {
        $this->safeDispatch(new NotificationEventData(
            event: $event, subjectType: Sale::class, subjectId: (int) $sale->id,
            eventVersion: $version, reference: $sale->reference_no, amount: $amount,
            warehouseId: (int) $sale->warehouse_id, customer: $sale->customer, date: $date
        ));
    }

    private function enabled(string $event): bool
    {
        $setting = NotificationSetting::where('event', $event)->first();
        return $setting && ($setting->notify_in_app || $setting->notify_mail || $setting->notify_sms || $setting->notify_whatsapp);
    }

    private function safeDispatch(NotificationEventData $event): void
    {
        try {
            app(NotificationService::class)->dispatch($event);
        } catch (Throwable $e) {
            report($e); // Notification delivery never rolls back an invoice or collection.
        }
    }
}

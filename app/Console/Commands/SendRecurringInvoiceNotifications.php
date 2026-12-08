<?php

namespace App\Console\Commands;

use App\Services\RecurringInvoiceNotificationService;
use App\Services\RecurringBusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendRecurringInvoiceNotifications extends Command
{
    protected $signature = 'invoices:recurring-notifications {--date= : Check invoices due through YYYY-MM-DD} {--limit=200 : Maximum invoices per event}';
    protected $description = 'Dispatch configured due and overdue recurring invoice notifications';

    public function handle(RecurringInvoiceNotificationService $service): int
    {
        $date = $this->option('date') ?: app(RecurringBusinessClock::class)->today()->toDateString();
        $limit = (int) $this->option('limit');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || !CarbonImmutable::hasFormat($date, 'Y-m-d')
            || $limit < 1 || $limit > 1000) {
            $this->error('Use a valid YYYY-MM-DD date and a limit between 1 and 1000.');
            return self::FAILURE;
        }
        try {
            $result = $service->dueAndOverdue(CarbonImmutable::parse($date), $limit);
        } catch (\Throwable $e) {
            report($e);
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info("Due {$result['due']}; overdue {$result['overdue']}.");
        return self::SUCCESS;
    }
}

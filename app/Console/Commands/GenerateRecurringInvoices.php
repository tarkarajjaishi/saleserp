<?php

namespace App\Console\Commands;

use App\Services\RecurringInvoiceService;
use App\Services\RecurringBusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class GenerateRecurringInvoices extends Command
{
    protected $signature = 'invoices:generate-recurring {--date= : Process occurrences due through YYYY-MM-DD} {--limit=25 : Maximum occurrences per run} {--include-manual : Include active templates with automatic generation disabled}';
    protected $description = 'Generate due service invoices from active recurring templates';

    public function handle(RecurringInvoiceService $service): int
    {
        $date = $this->option('date') ?: app(RecurringBusinessClock::class)->today()->toDateString();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || !CarbonImmutable::hasFormat($date, 'Y-m-d')) {
            $this->error('Use a valid YYYY-MM-DD date.');
            return self::FAILURE;
        }
        $limit = (int) $this->option('limit');
        if ($limit < 1 || $limit > 100) {
            $this->error('The limit must be between 1 and 100.');
            return self::FAILURE;
        }
        try {
            $result = $service->run(CarbonImmutable::parse($date), $limit, (bool) $this->option('include-manual'));
        } catch (\Throwable $e) {
            report($e);
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info("Generated {$result['generated']}; failed {$result['failed']}.");
        return $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}

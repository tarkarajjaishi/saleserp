<?php

namespace App\Console\Commands;

use App\Models\AccountingCogsQueue;
use App\Services\AccountingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Retries per-sale COGS journals that failed while the revenue journal posted.
 * Failures are listed in accounting_cogs_queue and on the Accounting Health
 * page (technical details), which offers the same retry per row.
 */
class AccountingRetryCogsCommand extends Command
{
    protected $signature = 'accounting:retry-cogs
        {--id=* : Retry only these accounting_cogs_queue IDs}
        {--list : List failed COGS postings without retrying}';

    protected $description = 'Retry failed per-sale COGS journals (inventory_posting_mode = per_sale)';

    public function handle(AccountingService $accounting): int
    {
        if (!Schema::hasTable('accounting_cogs_queue')) {
            $this->error('The accounting_cogs_queue table does not exist. Run php artisan migrate --force first.');
            return self::FAILURE;
        }

        $ids = array_filter(array_map('intval', (array) $this->option('id')));
        $rows = AccountingCogsQueue::where('status', 'failed')
            ->when($ids, fn ($query) => $query->whereIn('id', $ids))
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            $this->info('No failed COGS postings.');
            return self::SUCCESS;
        }

        if ($this->option('list')) {
            $this->table(['ID', 'Source', 'Source ID', 'Attempts', 'Last error'], $rows->map(fn ($row) => [
                $row->id, class_basename($row->source_type), $row->source_id, $row->attempts, $row->last_error,
            ])->all());
            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($rows as $row) {
            $result = $accounting->retryInventoryCost($row);
            $row->refresh();
            $label = class_basename($row->source_type) . ' #' . $row->source_id;
            if (!$result->success) {
                $failed++;
                $this->error($label . ': ' . $result->error);
            } elseif ($row->status === 'reversed') {
                $this->line($label . ': source is no longer posted; nothing to do.');
            } else {
                $this->info($label . ': ' . ($result->journalEntry ? 'posted ' . $result->journalEntry->reference_no : 'no inventory cost to post') . '.');
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}

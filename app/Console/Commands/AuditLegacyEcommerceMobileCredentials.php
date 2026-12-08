<?php

namespace App\Console\Commands;

use App\Services\LegacyEcommerceMobileCredentialRemediator;
use Illuminate\Console\Command;

class AuditLegacyEcommerceMobileCredentials extends Command
{
    protected $signature = 'ecommerce:audit-legacy-mobile-credentials {--json : Emit machine-readable JSON}';

    protected $description = 'Read-only inventory of accounts carrying the historical ecommerce mobile demo credential';

    public function handle(LegacyEcommerceMobileCredentialRemediator $remediator): int
    {
        $records = $remediator->inspect();

        if ($this->option('json')) {
            $this->line($records->toJson(JSON_PRETTY_PRINT));
        } else {
            $this->table(
                ['User ID', 'Customer ID', 'Links', 'User active', 'Customer active', 'Deleted', 'Phone', 'Classification'],
                $records->map(fn ($record) => [
                    $record['user_id'],
                    $record['customer_id'] ?? '-',
                    $record['linked_customers'],
                    $record['user_active'] ? 'yes' : 'no',
                    $record['customer_active'] === null ? '-' : ($record['customer_active'] ? 'yes' : 'no'),
                    $record['user_deleted'] ? 'yes' : 'no',
                    $record['phone'],
                    $record['classification'],
                ])->all()
            );
            $this->info('Potential records: '.$records->count());
        }

        return self::SUCCESS;
    }
}

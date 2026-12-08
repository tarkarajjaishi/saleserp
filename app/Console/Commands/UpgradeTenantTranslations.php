<?php

namespace App\Console\Commands;

use App\Localization\SaasTranslationUpgrade;
use Illuminate\Console\Command;

class UpgradeTenantTranslations extends Command
{
    protected $signature = 'localization:upgrade-tenants {--with-migrations : Run tenant and module migrations first} {--seed : Run the main tenant seeder after preserving translations} {--tenants=* : Limit to existing tenant IDs}';
    protected $description = 'Explicitly preserve and upgrade existing SaaS tenant translations with private backups and reports';

    public function handle(): int
    {
        try {
            $result = (new SaasTranslationUpgrade())->run((bool) $this->option('with-migrations'),
                (bool) $this->option('seed'), $this->option('tenants') ?: null);
            $this->info('Tenant translation upgrade completed. Private report: '.$result['report_path']);
            return self::SUCCESS;
        } catch (\Throwable $error) {
            report($error);
            $this->error($error->getMessage());
            return self::FAILURE;
        }
    }
}

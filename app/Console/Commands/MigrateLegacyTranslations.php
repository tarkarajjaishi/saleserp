<?php
namespace App\Console\Commands;

use App\Localization\LegacyMigrator;
use Illuminate\Console\Command;

class MigrateLegacyTranslations extends Command
{
    protected $signature = 'localization:migrate-legacy {--apply : Apply after creating private backup} {--english-only : Leave optional legacy languages in the backup}';
    protected $description = 'Back up legacy translations/defaults and report migration; dry run by default.';
    public function handle(LegacyMigrator $migrator): int
    {
        $report = $migrator->migrate((bool) $this->option('apply'), (bool) $this->option('english-only'));
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return self::SUCCESS;
    }
}

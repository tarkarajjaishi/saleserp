<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Compatibility command: never auto-installs bundled optional packs. */
class SyncTranslationsCommand extends Command
{
    protected $signature = 'translations:sync {--locale= : Already-installed canonical locale}';
    protected $description = 'Compatibility alias for localization:update-packs; installed languages only.';
    public function handle(): int
    {
        return $this->call('localization:update-packs', array_filter(['--locale' => $this->option('locale')], fn ($value) => $value !== null));
    }
}
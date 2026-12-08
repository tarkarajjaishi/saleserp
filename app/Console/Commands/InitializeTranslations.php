<?php
namespace App\Console\Commands;

use App\Localization\LocalizationStore;
use Illuminate\Console\Command;

class InitializeTranslations extends Command
{
    protected $signature = 'localization:initialize';
    protected $description = 'Explicitly initialize English without overwriting edits/default or installing optional packs.';
    public function handle(LocalizationStore $store): int
    {
        $store->initializeEnglish(); $this->info('English initialized.'); return self::SUCCESS;
    }
}

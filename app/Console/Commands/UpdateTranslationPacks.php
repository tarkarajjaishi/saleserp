<?php
namespace App\Console\Commands;

use App\Localization\LocalizationStore;
use Illuminate\Console\Command;

class UpdateTranslationPacks extends Command
{
    protected $signature = 'localization:update-packs {--locale= : Update one already-installed locale}';
    protected $description = 'Update installed supplied values, preserving overrides, defaults, enabled state and preferences.';
    public function handle(LocalizationStore $store): int
    {
        $languages = $store->languages();
        if ($locale = $this->option('locale')) {
            if (!$store->installed($locale, false)) { $this->error('That canonical locale is not installed.'); return self::FAILURE; }
            $languages = $languages->where('locale', $locale);
        }
        $store->db()->transaction(function () use ($store, $languages) {
            foreach ($languages as $language) $store->updatePack($language->locale);
        });
        $this->info('Updated '.$languages->count().' installed pack(s).'); return self::SUCCESS;
    }
}

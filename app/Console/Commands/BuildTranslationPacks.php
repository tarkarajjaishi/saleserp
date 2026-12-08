<?php
namespace App\Console\Commands;

use App\Localization\PackBuilder;
use App\Localization\PackCatalog;
use Illuminate\Console\Command;

class BuildTranslationPacks extends Command
{
    protected $signature = 'localization:build-packs';
    protected $description = 'Developer release operation: normalize and rebuild SalePro JSON packs; no translation service.';
    public function handle(PackBuilder $builder, PackCatalog $catalog): int
    {
        $report = $builder->build(); $catalog->reset();
        $this->info($report['english_count'].' English entries; '.count($report['coverage']).' packs; '.count($report['review']).' invalid values retained in private review report.');
        return self::SUCCESS;
    }
}

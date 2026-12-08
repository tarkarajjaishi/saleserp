<?php

namespace App\Console\Commands;

use App\Services\ProductSearchIndexMaintenance;
use Illuminate\Console\Command;
use Throwable;

class ProductSearchIndexCommand extends Command
{
    protected $signature = 'product-search:index {--supervised : Confirm an approved maintenance window and backup} {--remove : Remove the optional triggers and gram table}';
    protected $description = 'Explicitly build/recover or remove the optional purchase search index (never part of normal migrations)';

    public function handle(ProductSearchIndexMaintenance $maintenance): int
    {
        if (!app()->runningInConsole() || !$this->option('supervised')) {
            $this->error('This operation requires a supervised CLI maintenance window; pass --supervised.');
            return self::FAILURE;
        }
        $old = config('salepro_product_search.allow_supervised_backfill');
        config(['salepro_product_search.allow_supervised_backfill' => true]);
        try {
            if ($this->option('remove')) $maintenance->remove();
            else $maintenance->rebuild();
            $this->info($this->option('remove') ? 'Optional index removed; universal search remains available.'
                : 'Optional index is ready. Set SALEPRO_PRODUCT_SEARCH_BACKEND=auto to opt in.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        } finally {
            config(['salepro_product_search.allow_supervised_backfill' => $old]);
        }
    }
}

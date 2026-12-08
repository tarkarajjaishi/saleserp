<?php

namespace App\Localization;

use RuntimeException;
use Illuminate\Support\Facades\Cache;

/** Explicit standalone updater hook; never called from application boot. */
class StandaloneTranslationUpgrade
{
    public function run(?string $connection = null): array
    {
        if (config('database.connections.saleprosaas_landlord')) {
            return ['status' => 'skipped', 'reason' => 'Standalone updater only.'];
        }
        return $this->runForConnection($connection ?? config('database.default'), 'standalone');
    }

    protected function runForConnection(string $connection, string $mode): array
    {
        // A legacy all-language import can outlast PHP's usual web timeout.
        if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) @set_time_limit(600);

        // The first update request can still have the old providers/config in
        // memory after extracting the release ZIP. Construct fresh dependencies
        // from the installed release instead of relying on those bindings.
        $previousConfig = config('localization');
        config(['localization' => require config_path('localization.php')]);
        $catalog = new PackCatalog();
        $store = new LocalizationStore(new LocalizationContext(
            config('localization.scope'), config('localization.product'),
            $connection
        ), $catalog);

        $lock = null;
        try {
            // store() bypasses Stancl's magic tag wrapper for atomic locks.
            // The database identity itself separates installations and tenants.
            $lock = Cache::store()->lock('localization:'.$mode.'-upgrade:'.$store->context->identity(), 900);
            if (!$lock->get()) {
                $lock = null;
                throw new RuntimeException('A translation upgrade is already running for this installation. Retry after it finishes.');
            }
            foreach (['settings', 'languages', 'entries', 'imports', 'changes', 'preferences'] as $table) {
                if (!$store->db()->getSchemaBuilder()->hasTable('localization_'.$table)) {
                    throw new RuntimeException('Translation schema is incomplete. Enable database migrations for this update and retry.');
                }
            }

            $report = ['status' => 'already_initialized', 'updated_packs' => []];
            if (!$store->settings()) {
                $schema = $store->db()->getSchemaBuilder();
                if ($schema->hasTable('languages') && $store->db()->table('languages')->exists()) {
                    $migrator = new LegacyMigrator($store, $catalog);
                    $dryRun = $migrator->migrate();
                    $applied = $migrator->migrate(true);
                    $report = ['status' => 'legacy_migrated', 'dry_run' => $dryRun, 'applied' => $applied, 'updated_packs' => []];
                } else {
                    $store->initializeEnglish();
                    $report['status'] = 'english_initialized';
                }
            }

            // Later releases update supplied values only for installed locales.
            // A retry/unchanged ZIP does not re-import legacy data or packs.
            $store->db()->transaction(function () use ($store, $catalog, &$report) {
                $store->table('settings')->lockForUpdate()->first();
                foreach ($store->languages() as $language) {
                    $pack = $catalog->pack($language->locale);
                    $checksum = $store->table('imports')->where('locale', $language->locale)
                        ->orderByDesc('id')->value('checksum');
                    if ($checksum !== $pack['manifest']['checksum'] || $language->pack_version !== $pack['manifest']['pack_version']) {
                        $store->updatePack($language->locale);
                        $report['updated_packs'][] = $language->locale;
                    }
                }
            });
            return $report;
        } finally {
            $lock?->release();
            config(['localization' => $previousConfig]);
            if (app()->resolved(LocalizationStore::class)) app(LocalizationStore::class)->reset();
            app()->forgetInstance(LocalizationStore::class);
            app()->forgetInstance(LocalizationContext::class);
            if (app()->resolved(PackCatalog::class)) app(PackCatalog::class)->reset();
            if (app()->resolved('translator')) app('translator')->setLoaded([]);
        }
    }
}

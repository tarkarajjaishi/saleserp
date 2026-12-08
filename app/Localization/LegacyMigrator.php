<?php
namespace App\Localization;

/** Explicit migration adapter; always snapshots before applying. */
class LegacyMigrator
{
    public function __construct(private readonly LocalizationStore $store, private readonly PackCatalog $catalog) {}

    public function migrate(bool $apply = false, bool $englishOnly = false): array
    {
        $db = $this->store->db(); $schema = $db->getSchemaBuilder();
        $languages = $schema->hasTable('languages') ? $db->table('languages')->orderBy('id')->get()->all() : [];
        $translations = $schema->hasTable('translations') ? $db->table('translations')->orderBy('id')->get()->all() : [];
        $backup = storage_path('app/private/localization-backups/'.date('Ymd-His').'-'.bin2hex(random_bytes(5)));
        if (!@mkdir($backup, 0700, true)) throw new \RuntimeException('Cannot create the private translation backup directory.');
        // Full originals, including unsupported/custom rows, preserved outside public assets.
        $this->writeBackup($backup.'/legacy-database.json', compact('languages', 'translations'));
        foreach (['settings','languages','entries','imports','changes','preferences'] as $table) {
            if ($schema->hasTable('localization_'.$table)) $this->writeBackup($backup.'/localization-'.$table.'.json', $this->store->table($table)->get());
        }
        foreach (glob(resource_path('localization/packs/*.json')) ?: [] as $path) {
            $target = $backup.'/'.basename($path);
            if (!@copy($path, $target) || hash_file('sha256', $path) !== hash_file('sha256', $target)) {
                throw new \RuntimeException('Cannot verify the supplied-pack translation backup.');
            }
        }
        $supported = ['en' => []]; $unsupported = []; $default = null; $orphanCount = 0;
        foreach ($languages as $row) {
            $legacy = $row->language ?? $row->code ?? '';
            $locale = $this->catalog->canonical($legacy);
            if (!$locale) { $unsupported[] = $legacy; continue; }
            $supported[$locale] ??= [];
            if ($row->is_default) $default = $locale;
        }
        foreach ($translations as $row) {
            $locale = $this->catalog->canonical($row->locale);
            if (!$locale) { $unsupported[] = $row->locale; continue; }
            // Orphan rows do not make an optional locale installed.
            if (!array_key_exists($locale, $supported)) { $orphanCount++; continue; }
            $supported[$locale][] = ['kind' => 'group', 'namespace' => '*', 'group' => $row->group ?? 'db', 'key' => $row->key, 'value' => $row->value];
        }
        $unmatched = [];
        foreach ($supported as $locale => $entries) {
            $known = array_fill_keys(array_map([PackCatalog::class, 'hash'], $this->catalog->pack($locale)['entries']), true);
            foreach ($entries as $entry) {
                if (!isset($known[PackCatalog::hash($entry)])) $unmatched[] = ['locale' => $locale, 'group' => $entry['group'], 'key' => $entry['key']];
            }
        }
        $report = ['backup' => $backup, 'apply' => $apply, 'status' => $apply ? 'backed_up' : 'dry_run', 'supported' => array_keys($supported), 'unsupported' => array_values(array_unique($unsupported)), 'legacy_default' => $default, 'legacy_translation_count' => count($translations), 'unmatched_legacy_keys' => $unmatched, 'orphan_translation_count' => $orphanCount];
        // Verify a durable pre-apply report too. An unwritable backup must abort
        // before any customer translation is changed.
        $this->writeBackup($backup.'/migration-report.json', $report);
        if ($apply) {
            $alreadyInitialized = $this->store->settings() !== null;
            $db->transaction(function () use ($supported, $englishOnly, $default, $alreadyInitialized) {
                $this->store->initializeEnglish();
                foreach ($supported as $locale => $entries) {
                    if ($englishOnly && $locale !== 'en') continue;
                    if (!$this->store->installed($locale, false)) $this->store->addLanguage($locale);
                    $this->store->importLegacyValues($locale, $entries); $this->store->reset();
                }
                if (!$alreadyInitialized && !$englishOnly && $default && $this->store->installed($default)) $this->store->setDefault($default);
            });
            $this->store->reset();
            $report['status'] = 'applied';
            $this->writeBackup($backup.'/migration-report.json', $report);
        }
        return $report;
    }

    private function writeBackup(string $path, mixed $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (@file_put_contents($path, $json, LOCK_EX) !== strlen($json) || @file_get_contents($path) !== $json) {
            throw new \RuntimeException('Cannot write and verify the private translation backup.');
        }
    }
}

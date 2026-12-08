<?php

namespace App\Localization;

use App\Support\TranslationPackFile;

/** Developer release operation; reads only JSON packs and supplied language files, never customer DB values. */
class PackBuilder
{
    public function build(): array
    {
        $report = ['product' => 'salepro', 'version' => config('localization.catalog_version'), 'coverage' => [], 'review' => [], 'changed_sources' => [], 'duplicates' => [], 'ignored' => [], 'source_files' => []];
        $base = $this->existingPackEntries('en', $report);
        foreach (glob(base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/*.php')) ?: [] as $path) {
            $this->flatten($base, require $path, '*', basename($path, '.php'));
        }
        foreach ([base_path('lang/en'), resource_path('lang/en')] as $directory) {
            foreach (glob($directory.'/*.php') ?: [] as $path) $this->flatten($base, require $path, '*', basename($path, '.php'));
        }
        foreach ([base_path('lang/en.json'), resource_path('lang/en.json')] as $path) {
            if (is_file($path)) foreach (json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) as $key => $value) {
                if (is_string($value)) $this->put($base, 'json', '*', '*', (string) $key, $value);
            }
        }
        foreach ([base_path('lang/vendor/*/en/*.php'), resource_path('lang/vendor/*/en/*.php')] as $pattern) {
            foreach (glob($pattern) ?: [] as $path) $this->flatten($base, require $path, basename(dirname($path, 2)), basename($path, '.php'));
        }
        ksort($base);
        $report['english_count'] = count($base);
        $report['english_db_count'] = count(array_filter($base, fn ($e) => $e['group'] === 'db'));
        $directory = config('localization.pack_path');
        if (!is_dir($directory)) mkdir($directory, 0700, true);
        foreach (config('localization.languages') as $locale => $meta) {
            $target = $locale === 'en' ? $base : $this->existingPackEntries($locale, $report);
            $path = $directory.'/'.$locale.'.json';
            $previous = [];
            if (is_file($path)) {
                $old = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
                foreach ($old['entries'] ?? [] as $entry) $previous[PackCatalog::hash($entry)] = $entry;
            }
            $entries = []; $valid = 0; $missing = 0;
            foreach ($base as $hash => $entry) {
                $source = $entry['value'];
                if (isset($previous[$hash]) && $previous[$hash]['source'] !== $source) $report['changed_sources'][] = ['locale' => $locale, 'identity' => $hash, 'key' => $entry['key'], 'old_source' => $previous[$hash]['source'], 'source' => $source];
                $value = $locale === 'en' ? $source : ($target[$hash]['value'] ?? null);
                // Retain reviewed normalized values only while the English source matches.
                if ($locale !== 'en' && isset($previous[$hash]) && $previous[$hash]['source'] === $source && $previous[$hash]['value'] !== null) $value = $previous[$hash]['value'];
                if ($locale !== 'en' && $value !== null && trim($value) !== '') {
                    try { TranslationValueValidator::validate($source, $value); }
                    catch (\Illuminate\Validation\ValidationException $error) {
                        $report['review'][] = ['locale' => $locale, 'identity' => $hash, 'key' => $entry['key'], 'original_value' => $value, 'reason' => $error->errors()];
                        $value = null;
                    }
                }
                if ($value === null || trim($value) === '') { $missing++; $value = null; } else $valid++;
                $entries[] = array_diff_key($entry, ['value' => true]) + ['source' => $source, 'value' => $value];
            }
            $manifest = [
                'product' => 'salepro', 'locale' => $locale, 'name' => $meta['name'], 'native_name' => $meta['native_name'], 'direction' => $meta['direction'],
                'format_version' => 1, 'catalog_version' => config('localization.catalog_version'), 'pack_version' => config('localization.catalog_version'),
                'checksum' => hash('sha256', json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            ];
            file_put_contents($path, json_encode(compact('manifest', 'entries'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $report['coverage'][$locale] = ['valid_supplied' => $valid, 'fallback' => $missing, 'total' => count($entries)];
        }
        $reportPath = storage_path('app/private/localization-pack-review.json');
        if (!is_dir(dirname($reportPath))) mkdir(dirname($reportPath), 0700, true);
        file_put_contents($reportPath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $report;
    }

    private function existingPackEntries(string $locale, array &$report): array
    {
        $path = config('localization.pack_path').'/'.$locale.'.json';
        $report['source_files'][$locale] = hash_file('sha256', $path);
        $entries = [];
        foreach (TranslationPackFile::load($path)['entries'] as $row) {
            $entry = [
                'kind' => $row['kind'],
                'namespace' => $row['namespace'],
                'group' => $row['group'],
                'key' => $row['key'],
                'value' => $locale === 'en' ? $row['source'] : $row['value'],
            ];
            $hash = PackCatalog::hash($entry);
            if (isset($entries[$hash])) {
                $report['duplicates'][] = ['locale' => $locale, 'key' => $row['key']];
                continue;
            }
            $entries[$hash] = $entry;
        }
        return $entries;
    }

    private function put(array &$entries, string $kind, string $namespace, string $group, string $key, string $value): void
    {
        $entry = compact('kind', 'namespace', 'group', 'key', 'value');
        $entries[PackCatalog::hash($entry)] = $entry;
    }

    private function flatten(array &$entries, array $values, string $namespace, string $group, string $prefix = ''): void
    {
        foreach ($values as $key => $value) {
            $key = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) $this->flatten($entries, $value, $namespace, $group, $key);
            elseif (is_string($value)) $this->put($entries, 'group', $namespace, $group, $key, $value);
        }
    }
}

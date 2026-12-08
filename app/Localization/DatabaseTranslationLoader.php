<?php

namespace App\Localization;

use Illuminate\Translation\FileLoader;

class DatabaseTranslationLoader extends FileLoader
{
    public function load($locale, $group, $namespace = null)
    {
        if (LocalizationRuntime::isLandlord()) {
            $lines = parent::load($locale, $group, $namespace);
            if ($namespace !== null && $namespace !== '*') return $lines;
            // Shared pages (for example error pages) also use SalePro's English
            // labels. Landlord file values below always take precedence.
            if ($group === 'db' && is_file(config('localization.pack_path').'/en.json')) {
                foreach (app(PackCatalog::class)->pack('en')['entries'] as $entry) {
                    if ($entry['kind'] === 'group' && $entry['group'] === 'db' && $entry['namespace'] === '*') {
                        $lines[$entry['key']] ??= $entry['source'];
                    }
                }
            }
            // The landlord editor owns resources/lang/{code}.php, whose groups
            // differ from tenant packs. Read those files on each group load.
            foreach (array_unique(['master', 'en', (string) $locale]) as $code) {
                if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $code)) continue;
                $path = resource_path('lang/'.$code.'.php');
                if (!is_file($path)) continue;
                $data = require $path;
                if (is_array($data) && is_array($data[$group] ?? null)) {
                    $lines = array_replace_recursive($lines, $data[$group]);
                }
            }
            return $lines;
        }
        $catalog = app(PackCatalog::class);
        if (!is_file(config('localization.pack_path').'/en.json')) return parent::load('en', $group, $namespace);
        $store = app(LocalizationStore::class);
        $locale = $catalog->canonical($locale) ?? 'en';
        $kind = $group === '*' && $namespace === '*' ? 'json' : 'group';
        $namespace = $namespace ?? '*';
        $lines = [];
        foreach ($catalog->pack('en')['entries'] as $entry) {
            if ($entry['kind'] !== $kind || $entry['group'] !== $group || $entry['namespace'] !== $namespace) continue;
            if ($kind === 'json' || $group === 'db') $lines[$entry['key']] = $entry['source'];
            else \Illuminate\Support\Arr::set($lines, $entry['key'], $entry['source']);
        }
        // English framework/package defaults remain available before explicit DB initialization.
        if ($kind === 'group') {
            $lines = array_replace_recursive(parent::load('en', $group, $namespace), $lines);
        }
        $lines = array_replace_recursive($lines, $store->lines('en', $group, $namespace, $kind));
        if ($locale !== 'en') $lines = array_replace_recursive($lines, $store->lines($locale, $group, $namespace, $kind));
        return $lines;
    }
}

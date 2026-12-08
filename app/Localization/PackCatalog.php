<?php

namespace App\Localization;

class PackCatalog
{
    private array $loaded = [];

    public function canonical(string $locale): ?string
    {
        foreach (config('localization.languages', []) as $code => $meta) {
            foreach (array_unique([$code, $meta['legacy'], $meta['name'], ...($meta['aliases'] ?? [])]) as $alias) {
                if (strcasecmp($locale, $alias) === 0) return $code;
            }
        }
        return null;
    }

    public function languages(): array
    {
        return array_filter(config('localization.languages', []), fn ($meta, $code) =>
            is_file(config('localization.pack_path').'/'.$code.'.json'), ARRAY_FILTER_USE_BOTH);
    }

    public function reset(): void { $this->loaded = []; }

    public function pack(string $locale): array
    {
        if (!array_key_exists($locale, $this->languages())) {
            throw \Illuminate\Validation\ValidationException::withMessages(['locale' => 'Select a provided language.']);
        }
        if (isset($this->loaded[$locale])) return $this->loaded[$locale];
        $pack = json_decode(file_get_contents(config('localization.pack_path').'/'.$locale.'.json'), true, 512, JSON_THROW_ON_ERROR);
        $manifest = $pack['manifest'] ?? []; $entries = $pack['entries'] ?? null;
        $meta = config('localization.languages.'.$locale);
        if (!is_array($entries) || !array_is_list($entries) || ($manifest['product'] ?? null) !== 'salepro'
            || ($manifest['locale'] ?? null) !== $locale || ($manifest['format_version'] ?? null) !== 1
            || !is_string($manifest['catalog_version'] ?? null) || !is_string($manifest['pack_version'] ?? null)
            || trim($manifest['catalog_version'] ?? '') === '' || strlen($manifest['catalog_version'] ?? '') > 30
            || trim($manifest['pack_version'] ?? '') === '' || strlen($manifest['pack_version'] ?? '') > 30
            || ($manifest['direction'] ?? null) !== $meta['direction']
            || ($manifest['name'] ?? null) !== $meta['name'] || ($manifest['native_name'] ?? null) !== $meta['native_name']
            || !is_string($manifest['checksum'] ?? null)
            || !hash_equals($manifest['checksum'], hash('sha256', json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))) {
            throw new \RuntimeException('Invalid provided translation pack metadata/checksum.');
        }
        $seen = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || !in_array($entry['kind'] ?? null, ['json', 'group'], true)
                || !is_string($entry['key'] ?? null) || trim($entry['key']) === ''
                || !is_string($entry['source'] ?? null) || !array_key_exists('value', $entry)
                || !(is_string($entry['value']) || $entry['value'] === null)
                || !is_string($entry['namespace'] ?? null) || !is_string($entry['group'] ?? null)
                || !preg_match('/\A(?:\*|[a-zA-Z0-9_-]{1,150})\z/D', $entry['namespace'])
                || !preg_match('/\A(?:\*|[a-zA-Z0-9_-]{1,150})\z/D', $entry['group'])
                || ($entry['kind'] === 'json' && ($entry['namespace'] !== '*' || $entry['group'] !== '*'))) {
                throw new \RuntimeException('Invalid translation entry identity/type.');
            }
            $hash = self::hash($entry);
            if (isset($seen[$hash])) throw new \RuntimeException('Duplicate translation identity.');
            $seen[$hash] = true;
            if ($locale === 'en' && ($entry['value'] !== $entry['source'] || trim($entry['source']) === '')) throw new \RuntimeException('Invalid immutable English baseline.');
            if ($locale !== 'en' && $entry['value'] !== null && trim($entry['value']) !== '') {
                TranslationValueValidator::validate($entry['source'], $entry['value']);
            }
        }
        if ($locale !== 'en') {
            $baseline = $this->pack('en');
            if ($manifest['catalog_version'] !== $baseline['manifest']['catalog_version']) throw new \RuntimeException('Catalogue version mismatch.');
            $base = collect($baseline['entries'])->keyBy(fn ($e) => self::hash($e));
            if (count($entries) !== $base->count()) throw new \RuntimeException('Catalogue size mismatch.');
            foreach ($entries as $entry) {
                if (($base->get(self::hash($entry))['source'] ?? null) !== $entry['source']) throw new \RuntimeException('English source mismatch.');
            }
        }
        return $this->loaded[$locale] = $pack;
    }

    public static function hash(array $entry): string
    {
        return hash('sha256', json_encode([$entry['kind'], $entry['namespace'], $entry['group'], $entry['key']], JSON_UNESCAPED_UNICODE));
    }
}

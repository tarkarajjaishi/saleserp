<?php

namespace App\Localization;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LocalizationStore
{
    private ?bool $available = null;
    private $settings = null;
    private $languages = null;

    public function __construct(public readonly LocalizationContext $context, private readonly PackCatalog $catalog) {}

    public function db() { return DB::connection($this->context->connection); }

    public function table(string $table)
    {
        return $this->db()->table('localization_'.$table)->where('scope', $this->context->scope);
    }

    public function available(): bool
    {
        if ($this->available !== null) return $this->available;
        $name = $this->context->connection ?? config('database.default');
        if (!config("database.connections.{$name}.database")) return $this->available = false;
        $key = 'localization.available.'.$this->context->identity();
        $request = app()->bound('request') ? app('request') : null;
        if ($request && $request->attributes->has($key)) {
            return $this->available = $request->attributes->get($key);
        }
        $this->available = $this->db()->getSchemaBuilder()->hasTable('localization_settings');
        $request?->attributes->set($key, $this->available);
        return $this->available;
    }

    public function reset(): void
    {
        $this->available = null;
        $this->settings = null;
        $this->languages = null;
        if (app()->bound('request')) {
            app('request')->attributes->remove('localization.available.'.$this->context->identity());
        }
        if (app()->resolved('translator')) app('translator')->setLoaded([]);
    }

    public function settings()
    {
        if (!$this->available()) return null;
        if ($this->db()->transactionLevel() > 0) return $this->table('settings')->first();
        return $this->settings ??= $this->table('settings')->first();
    }

    public function languages()
    {
        if (!$this->available()) return collect();
        $query = $this->table('languages')->where('status', 'ready')->orderByRaw("locale = 'en' DESC")->orderBy('name');
        if ($this->db()->transactionLevel() > 0) return $query->get();
        return $this->languages ??= $query->get();
    }

    public function installed(string $locale, bool $enabled = true): bool
    {
        return $this->languages()->contains(fn ($row) => $row->locale === $locale && (!$enabled || $row->enabled));
    }

    public function defaultLocale(): string
    {
        $locale = $this->settings()?->default_locale ?? 'en';
        return $this->installed($locale) ? $locale : 'en';
    }

    /** Explicit installer/provisioning entry point; never invoked at boot. */
    public function initializeEnglish(): void
    {
        $this->db()->transaction(function () {
            $now = now();
            $this->db()->table('localization_settings')->insertOrIgnore([
                'scope' => $this->context->scope, 'default_locale' => 'en', 'revision' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->table('settings')->lockForUpdate()->first();
            if (!$this->table('languages')->where('locale', 'en')->exists()) $this->importPack('en');
        });
        $this->reset();
    }

    public function addLanguage(string $locale): void
    {
        $this->catalog->pack($locale);
        $this->db()->transaction(function () use ($locale) {
            if (!$this->table('settings')->lockForUpdate()->first()) {
                throw new \RuntimeException('Initialize English before adding languages.');
            }
            $existing = $this->table('languages')->where('locale', $locale)->first();
            if ($existing) {
                throw ValidationException::withMessages(['locale' => 'This language is already installed. Enable it from the language list.']);
            }
            $this->importPack($locale);
        });
        $this->reset();
    }

    /** Trusted release/CLI update only; preserves custom values. */
    public function updatePack(string $locale): void
    {
        $this->catalog->pack($locale);
        $this->db()->transaction(function () use ($locale) {
            $this->table('settings')->lockForUpdate()->first();
            if (!$this->table('languages')->where('locale', $locale)->exists()) abort(404);
            $this->importPack($locale);
        });
        $this->reset();
    }

    private function importPack(string $locale): void
    {
        $pack = $this->catalog->pack($locale);
        $meta = config('localization.languages.'.$locale);
        $now = now();
        $existing = $this->table('languages')->where('locale', $locale)->first();
        $this->table('entries')->where('locale', $locale)->update(['deprecated' => true]);
        $old = $this->table('entries')->where('locale', $locale)->get()->keyBy('key_hash');
        $rows = [];
        foreach ($pack['entries'] as $entry) {
            $hash = PackCatalog::hash($entry);
            $previous = $old->get($hash);
            if ($previous && $previous->key !== $entry['key']) throw new \RuntimeException('Translation identity collision.');
            $value = $entry['value'];
            if ($locale !== 'en' && $value !== null && $value !== '') $this->validateTokens($entry['source'], $value);
            $rows[] = [
                'scope' => $this->context->scope, 'locale' => $locale, 'kind' => $entry['kind'],
                'namespace' => $entry['namespace'], 'group' => $entry['group'], 'key' => $entry['key'],
                'key_hash' => $hash, 'source' => $entry['source'], 'supplied_value' => $value,
                'custom_value' => $previous?->custom_value, 'customized' => $previous?->customized ?? false,
                'needs_review' => $previous ? ($previous->needs_review || $previous->source !== $entry['source']) : false,
                'deprecated' => false, 'version' => $previous ? $previous->version + 1 : 1,
                'created_at' => $previous?->created_at ?? $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 150) as $chunk) {
            $this->db()->table('localization_entries')->upsert($chunk, ['scope', 'locale', 'key_hash'],
                ['source', 'supplied_value', 'needs_review', 'deprecated', 'version', 'updated_at']);
        }
        $this->db()->table('localization_languages')->updateOrInsert(['scope' => $this->context->scope, 'locale' => $locale], [
            'name' => $meta['name'], 'native_name' => $meta['native_name'], 'direction' => $meta['direction'],
            'enabled' => $existing?->enabled ?? true, 'status' => 'ready', 'pack_version' => $pack['manifest']['pack_version'],
            'created_at' => $existing?->created_at ?? $now, 'updated_at' => $now,
        ]);
        $this->db()->table('localization_imports')->insert([
            'scope' => $this->context->scope, 'locale' => $locale, 'pack_version' => $pack['manifest']['pack_version'],
            'checksum' => $pack['manifest']['checksum'], 'entry_count' => count($rows), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->audit($locale, null, 'pack_import', null, $pack['manifest']['pack_version']);
        $this->bump();
    }

    public function edit(int $id, int $version, ?string $value, bool $reset = false): void
    {
        $this->db()->transaction(function () use ($id, $version, $value, $reset) {
            $this->table('settings')->lockForUpdate()->first();
            $entry = $this->table('entries')->where('id', $id)->where('deprecated', false)->lockForUpdate()->first();
            if (!$entry) abort(404);
            if ((int) $entry->version !== $version) abort(409, 'This translation changed. Reload before saving.');
            if (!$reset && $value !== null && $value !== '') $this->validateTokens($entry->source, $value);
            $this->table('entries')->where('id', $id)->update([
                'custom_value' => $reset ? null : $value, 'customized' => !$reset,
                'needs_review' => false, 'version' => $version + 1, 'updated_at' => now(),
            ]);
            $this->audit($entry->locale, $id, $reset ? 'reset' : 'edit',
                $entry->customized ? $entry->custom_value : $entry->supplied_value, $reset ? $entry->supplied_value : $value);
            $this->bump();
        });
        $this->reset();
    }

    public function validateTokens(string $source, string $value): void
    {
        TranslationValueValidator::validate($source, $value);
    }

    public function setDefault(string $locale): void
    {
        $this->assertCanonicalLocale($locale);
        $this->db()->transaction(function () use ($locale) {
            $this->table('settings')->lockForUpdate()->first();
            if (!$this->table('languages')->where('locale', $locale)->where('enabled', true)->exists()) abort(422);
            $this->table('settings')->update(['default_locale' => $locale, 'updated_at' => now()]);
            $this->audit($locale, null, 'default', null, $locale);
            $this->bump();
        });
        $this->reset();
    }

    public function enable(string $locale, bool $enabled): void
    {
        $this->assertCanonicalLocale($locale);
        $this->db()->transaction(function () use ($locale, $enabled) {
            $settings = $this->table('settings')->lockForUpdate()->first();
            if ($locale === 'en' && !$enabled) abort(422, 'English cannot be disabled.');
            if (!$enabled && $settings?->default_locale === $locale) abort(422, 'Choose another default language first.');
            if (!$this->table('languages')->where('locale', $locale)->exists()) abort(404);
            $this->table('languages')->where('locale', $locale)->update(['enabled' => $enabled, 'updated_at' => now()]);
            $this->audit($locale, null, $enabled ? 'enable' : 'disable', null, null);
            $this->bump();
        });
        $this->reset();
    }

    public function userLocale(?int $userId): ?string
    {
        if (!$userId || !$this->available()) return null;
        return $this->table('preferences')->where('user_id', $userId)->value('locale');
    }

    public function saveUserLocale(?int $userId, string $locale): void
    {
        if (!$this->installed($locale)) abort(422, 'Select an active installed language.');
        if ($userId) $this->db()->table('localization_preferences')->updateOrInsert([
            'scope' => $this->context->scope, 'user_id' => $userId,
        ], ['locale' => $locale, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function lines(string $locale, string $group, string $namespace, string $kind): array
    {
        if (!$this->installed($locale)) return [];
        $revision = $this->settings()?->revision ?? 0;
        $key = 'localization:locale:'.$this->context->identity().':'.$revision.':'.$locale;
        $load = function () use ($locale) {
            $entries = $this->table('entries')->where('locale', $locale)->where('deprecated', false)->get();
            $groups = [];
            foreach ($entries as $entry) {
                $value = $entry->customized ? $entry->custom_value : $entry->supplied_value;
                if ($value === null || trim($value) === '') continue;
                if ($entry->customized && $entry->needs_review) {
                    try { $this->validateTokens($entry->source, $value); }
                    catch (ValidationException $error) { continue; }
                }
                $groups[$entry->kind][$entry->namespace][$entry->group] ??= [];
                if ($entry->kind === 'json' || $entry->group === 'db') {
                    $groups[$entry->kind][$entry->namespace][$entry->group][$entry->key] = $value;
                } else {
                    \Illuminate\Support\Arr::set($groups[$entry->kind][$entry->namespace][$entry->group], $entry->key, $value);
                }
            }
            return $groups;
        };
        // Never publish uncommitted translations into a shared cache.
        $groups = $this->db()->transactionLevel() > 0 ? $load() : Cache::remember($key, 86400, $load);
        return $groups[$kind][$namespace][$group] ?? [];
    }

    public function importLegacyValues(string $locale, array $entries): int
    {
        $count = $this->db()->transaction(function () use ($locale, $entries) {
            $this->table('settings')->lockForUpdate()->first();
            $count = 0;
            foreach ($entries as $entry) {
                $row = $this->table('entries')->where('locale', $locale)->where('key_hash', PackCatalog::hash($entry))->first();
                if (!$row || $row->customized || $entry['value'] === $row->supplied_value) continue;
                // Preserve old customer values, including invalid legacy placeholders, for review.
                $this->table('entries')->where('id', $row->id)->update([
                    'custom_value' => $entry['value'], 'customized' => true, 'needs_review' => true,
                    'version' => $row->version + 1, 'updated_at' => now(),
                ]);
                $this->audit($locale, $row->id, 'legacy_import', $row->supplied_value, $entry['value']);
                $count++;
            }
            $this->bump();
            return $count;
        });
        $this->reset();
        return $count;
    }

    private function bump(): void { $this->table('settings')->increment('revision', 1, ['updated_at' => now()]); }

    private function assertCanonicalLocale(string $locale): void
    {
        if (!array_key_exists($locale, config('localization.languages'))) {
            throw ValidationException::withMessages(['locale' => 'Select a provided language using its locale code.']);
        }
    }

    private function audit(string $locale, ?int $id, string $action, ?string $old, ?string $new): void
    {
        $this->db()->table('localization_changes')->insert([
            'scope' => $this->context->scope, 'locale' => $locale, 'entry_id' => $id,
            'actor_id' => auth()->id(), 'action' => $action, 'old_value' => $old, 'new_value' => $new,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

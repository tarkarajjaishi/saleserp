<?php

use App\Localization\LocalizationStore;
use App\Localization\PackCatalog;
use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $messages = ['en' => 'Add Product', 'ar' => 'إضافة منتج'];
        $hasLegacyTranslations = Schema::hasTable('translations');

        DB::transaction(function () use ($messages, $hasLegacyTranslations) {
            if ($hasLegacyTranslations) {
                foreach ($messages as $locale => $value) {
                    $identity = ['locale' => $locale, 'group' => 'db', 'key' => 'add_product'];
                    if (!DB::table('translations')->where($identity)->exists()) {
                        // Preserve a customer label created for the old repair's
                        // incorrect uppercase key when the canonical key is absent.
                        $previous = DB::table('translations')->where([
                            'locale' => $locale, 'group' => 'db', 'key' => 'Add Product',
                        ])->first();
                        DB::table('translations')->insert($identity + [
                            'value' => $previous ? $previous->value : $value,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }
            }

            // Newer installations resolve labels from the scoped localization store.
            // Use the migration's current connection and trusted configured scope;
            // never initialize another scope, install a language, or switch databases.
            $scope = config('localization.scope');
            if (!is_string($scope) || !preg_match('/^[a-z0-9:_-]{1,100}$/D', $scope)) return;
            foreach (['localization_settings', 'localization_languages', 'localization_entries'] as $table) {
                if (!Schema::hasTable($table)) return;
            }
            if (!DB::table('localization_settings')->where('scope', $scope)->lockForUpdate()->first()) return;

            $entry = ['kind' => 'group', 'namespace' => '*', 'group' => 'db', 'key' => 'add_product'];
            $changed = false;
            foreach ($messages as $locale => $value) {
                if (!DB::table('localization_languages')->where([
                    'scope' => $scope, 'locale' => $locale, 'status' => 'ready',
                ])->exists()) continue;

                $identity = ['scope' => $scope, 'locale' => $locale, 'key_hash' => PackCatalog::hash($entry)];
                if (DB::table('localization_entries')->where($identity)->exists()) continue;

                $legacy = $hasLegacyTranslations ? DB::table('translations')->where([
                    'locale' => $locale, 'group' => 'db', 'key' => 'add_product',
                ])->first() : null;
                $customized = $legacy && $legacy->value !== $value;
                DB::table('localization_entries')->insert($identity + $entry + [
                    'source' => 'Add Product', 'supplied_value' => $value,
                    'custom_value' => $customized ? $legacy->value : null,
                    'customized' => (bool) $customized, 'needs_review' => false,
                    'deprecated' => false, 'version' => 1,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $changed = true;
            }
            if ($changed) {
                DB::table('localization_settings')->where('scope', $scope)
                    ->increment('revision', 1, ['updated_at' => now()]);
            }
        });

        if ($hasLegacyTranslations) Translation::forgetCachedTranslations();
        if (app()->resolved(LocalizationStore::class)) app(LocalizationStore::class)->reset();
        if (app()->resolved('translator')) app('translator')->setLoaded([]);
    }

    public function down(): void
    {
        // These labels may have been customized after installation; retain them.
    }
};

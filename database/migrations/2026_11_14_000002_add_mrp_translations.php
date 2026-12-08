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
        $messages = [
            'enable_mrp' => ['en' => 'Enable MRP', 'ar' => 'تفعيل السعر الأقصى', 'bn' => 'এমআরপি চালু করুন'],
            'mrp_price' => ['en' => 'MRP Price', 'ar' => 'السعر الأقصى', 'bn' => 'এমআরপি মূল্য'],
            'mrp_selling_price' => ['en' => 'Selling Price', 'ar' => 'سعر البيع', 'bn' => 'বিক্রয় মূল্য'],
            'mrp_item_saving' => ['en' => 'Item Saving', 'ar' => 'التوفير على الصنف', 'bn' => 'পণ্যে সাশ্রয়'],
            'mrp_total_savings' => ['en' => 'Total Savings', 'ar' => 'إجمالي التوفير', 'bn' => 'মোট সাশ্রয়'],
            'mrp_savings_scope' => ['en' => 'MRP items only', 'ar' => 'على أصناف السعر الأقصى فقط', 'bn' => 'শুধু এমআরপি পণ্যের জন্য'],
            'mrp_original_sale_savings' => ['en' => 'Original Sale Savings', 'ar' => 'توفير البيع الأصلي', 'bn' => 'মূল বিক্রয়ে সাশ্রয়'],
        ];

        $hasLegacy = Schema::hasTable('translations');
        $changed = DB::transaction(function () use ($messages, $hasLegacy): array {
            $changed = ['legacy' => false, 'canonical' => false];
            if ($hasLegacy) {
                foreach ($messages as $key => $translations) {
                    foreach ($translations as $locale => $value) {
                        $identity = ['locale' => $locale, 'group' => 'db', 'key' => $key];
                        if (!DB::table('translations')->where($identity)->exists()) {
                            DB::table('translations')->insert($identity + [
                                'value' => $value, 'created_at' => now(), 'updated_at' => now(),
                            ]);
                            $changed['legacy'] = true;
                        }
                    }
                }
            }

            $scope = config('localization.scope');
            if (!is_string($scope) || !preg_match('/^[a-z0-9:_-]{1,100}$/D', $scope)) return $changed;
            foreach (['localization_settings', 'localization_languages', 'localization_entries'] as $table) {
                if (!Schema::hasTable($table)) return $changed;
            }
            if (!DB::table('localization_settings')->where('scope', $scope)->lockForUpdate()->first()) return $changed;

            $locales = DB::table('localization_languages')->where(['scope' => $scope, 'status' => 'ready'])->pluck('locale');
            foreach ($locales as $locale) {
                foreach ($messages as $key => $translations) {
                    $entry = ['kind' => 'group', 'namespace' => '*', 'group' => 'db', 'key' => $key];
                    $identity = ['scope' => $scope, 'locale' => $locale, 'key_hash' => PackCatalog::hash($entry)];
                    if (DB::table('localization_entries')->where($identity)->exists()) continue;
                    $legacy = $hasLegacy ? DB::table('translations')->where([
                        'locale' => $locale, 'group' => 'db', 'key' => $key,
                    ])->first() : null;
                    $value = $translations[$locale] ?? null;
                    $customized = $legacy && $legacy->value !== $value;
                    DB::table('localization_entries')->insert($identity + $entry + [
                        'source' => $translations['en'], 'supplied_value' => $value,
                        'custom_value' => $customized ? $legacy->value : null,
                        'customized' => (bool) $customized, 'needs_review' => (bool) $customized,
                        'deprecated' => false, 'version' => 1,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $changed['canonical'] = true;
                }
            }
            if ($changed['canonical']) {
                DB::table('localization_settings')->where('scope', $scope)->increment('revision', 1, ['updated_at' => now()]);
            }
            return $changed;
        });

        if ($changed['legacy']) Translation::forgetCachedTranslations();
        if ($changed['canonical'] && app()->resolved(LocalizationStore::class)) app(LocalizationStore::class)->reset();
        if ($changed['legacy'] || $changed['canonical']) {
            if (app()->resolved(PackCatalog::class)) app(PackCatalog::class)->reset();
            if (app()->resolved('translator')) app('translator')->setLoaded([]);
        }
    }

    public function down(): void
    {
        // Preserve customer-edited translations.
    }
};

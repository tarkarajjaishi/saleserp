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
        // New receipt labels, with English fallback for all other installed locales.
        $messages = [
    'receipt_regular_price' => ['en' => 'Regular', 'ar' => 'السعر الأصلي', 'bn' => 'নিয়মিত মূল্য'],
    'receipt_item_savings' => ['en' => 'Item savings', 'ar' => 'التوفير على الصنف', 'bn' => 'পণ্যে সাশ্রয়'],
    'receipt_total_savings' => ['en' => 'You saved', 'ar' => 'وفّرت', 'bn' => 'আপনার সাশ্রয়'],
    'receipt_savings_included' => ['en' => 'Savings already included above', 'ar' => 'تم احتساب التوفير ضمن المبالغ أعلاه', 'bn' => 'এই সাশ্রয় উপরের হিসাবেই ধরা হয়েছে'],
    'receipt_original_sale_savings' => ['en' => 'Original sale savings', 'ar' => 'التوفير في البيع الأصلي', 'bn' => 'মূল বিক্রয়ে সাশ্রয়'],
    'receipt_after_item_discounts' => ['en' => 'After item discounts', 'ar' => 'بعد خصومات الأصناف', 'bn' => 'পণ্যের ছাড়ের পর'],
    'receipt_unit_prices_exclude_tax' => ['en' => 'Unit prices exclude tax', 'ar' => 'أسعار الوحدات لا تشمل الضريبة', 'bn' => 'একক মূল্যে কর অন্তর্ভুক্ত নয়'],
    'receipt_unit_prices_include_tax' => ['en' => 'Unit prices include tax', 'ar' => 'أسعار الوحدات تشمل الضريبة', 'bn' => 'একক মূল্যে কর অন্তর্ভুক্ত'],
    'pos_show_item_discounts' => ['en' => 'Show discounts on receipt items', 'ar' => 'إظهار الخصومات لكل صنف في الإيصال', 'bn' => 'রসিদে প্রতিটি পণ্যের ছাড় দেখান'],
    'pos_show_item_discounts_help' => ['en' => 'Show the regular price and savings below discounted items. Total savings are always shown.', 'ar' => 'عرض السعر الأصلي والتوفير أسفل الأصناف المخفضة. يظهر إجمالي التوفير دائمًا.', 'bn' => 'ছাড়যুক্ত পণ্যের নিচে নিয়মিত মূল্য ও সাশ্রয় দেখান। মোট সাশ্রয় সবসময় দেখানো হবে।'],
];
        $hasLegacyTranslations = Schema::hasTable('translations');

        $changed = DB::transaction(function () use ($messages, $hasLegacyTranslations) {
            $changed = ['legacy' => false, 'canonical' => false];
            if ($hasLegacyTranslations) {
                foreach ($messages as $key => $translations) {
                    foreach ($translations as $locale => $value) {
                        $identity = ['locale' => $locale, 'group' => 'db', 'key' => $key];
                        if (DB::table('translations')->where($identity)->exists()) continue;
                        DB::table('translations')->insert($identity + [
                            'value' => $value, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $changed['legacy'] = true;
                    }
                }
            }

            // Work only in this migration's database and trusted configured scope.
            // Installing a pack/language or initializing a scope is an explicit separate operation.
            $scope = config('localization.scope');
            if (!is_string($scope) || !preg_match('/^[a-z0-9:_-]{1,100}$/D', $scope)) return $changed;
            foreach (['localization_settings', 'localization_languages', 'localization_entries'] as $table) {
                if (!Schema::hasTable($table)) return $changed;
            }
            if (!DB::table('localization_settings')->where('scope', $scope)->lockForUpdate()->first()) return $changed;

            $locales = DB::table('localization_languages')->where([
                'scope' => $scope, 'status' => 'ready',
            ])->pluck('locale');

            foreach ($locales as $locale) {
                foreach ($messages as $key => $translations) {
                    $entry = ['kind' => 'group', 'namespace' => '*', 'group' => 'db', 'key' => $key];
                    $identity = ['scope' => $scope, 'locale' => $locale, 'key_hash' => PackCatalog::hash($entry)];
                    if (DB::table('localization_entries')->where($identity)->exists()) continue;

                    $value = $translations[$locale] ?? null;
                    $legacy = $hasLegacyTranslations ? DB::table('translations')->where([
                        'locale' => $locale, 'group' => 'db', 'key' => $key,
                    ])->first() : null;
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
                DB::table('localization_settings')->where('scope', $scope)
                    ->increment('revision', 1, ['updated_at' => now()]);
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
        // Customer values and the updated language-pack catalogue must remain intact.
    }
};

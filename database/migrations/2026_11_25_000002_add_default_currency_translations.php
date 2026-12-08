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
            'currency_default_badge' => ['en' => 'Default', 'ar' => 'افتراضية', 'bn' => 'ডিফল্ট'],
            'currency_set_default' => ['en' => 'Set as default', 'ar' => 'تعيين كافتراضية', 'bn' => 'ডিফল্ট হিসেবে সেট করুন'],
            'currency_set_default_confirm' => [
                'en' => 'Make :name the default currency? Its exchange rate becomes 1 and the other exchange rates are recalculated against it. Amounts already recorded are not converted.',
                'ar' => 'جعل :name العملة الافتراضية؟ يصبح سعر صرفها 1 وتُعاد حساب أسعار الصرف الأخرى على أساسها. لا يتم تحويل المبالغ المسجلة سابقًا.',
                'bn' => ':name কে ডিফল্ট মুদ্রা করবেন? এর বিনিময় হার ১ হবে এবং অন্য মুদ্রার বিনিময় হার এর ভিত্তিতে নতুন করে হিসাব হবে। আগে রেকর্ড করা পরিমাণ রূপান্তর হবে না।',
            ],
            'currency_default_set' => ['en' => 'Default currency updated', 'ar' => 'تم تحديث العملة الافتراضية', 'bn' => 'ডিফল্ট মুদ্রা হালনাগাদ হয়েছে'],
            'currency_default_rate_locked' => [
                'en' => 'This is your default currency, so its exchange rate is always 1.',
                'ar' => 'هذه عملتك الافتراضية، لذا سعر صرفها دائمًا 1.',
                'bn' => 'এটি আপনার ডিফল্ট মুদ্রা, তাই এর বিনিময় হার সবসময় ১।',
            ],
            'currency_rate_one_reserved' => [
                'en' => 'Only the default currency can have an exchange rate of 1. To make this currency your default, use Set as default in the currency list.',
                'ar' => 'سعر الصرف 1 مخصص للعملة الافتراضية فقط. لجعل هذه العملة افتراضية استخدم «تعيين كافتراضية» في قائمة العملات.',
                'bn' => 'শুধু ডিফল্ট মুদ্রার বিনিময় হার ১ হতে পারে। এই মুদ্রাকে ডিফল্ট করতে মুদ্রার তালিকায় "ডিফল্ট হিসেবে সেট করুন" ব্যবহার করুন।',
            ],
            'currency_default_cannot_delete' => [
                'en' => 'The default currency cannot be deleted. Set another currency as default first.',
                'ar' => 'لا يمكن حذف العملة الافتراضية. عيّن عملة أخرى كافتراضية أولًا.',
                'bn' => 'ডিফল্ট মুদ্রা মুছে ফেলা যাবে না। আগে অন্য একটি মুদ্রাকে ডিফল্ট করুন।',
            ],
            'currency_default_inactive' => [
                'en' => 'This currency has been deleted and cannot be the default.',
                'ar' => 'تم حذف هذه العملة ولا يمكن أن تكون الافتراضية.',
                'bn' => 'এই মুদ্রাটি মুছে ফেলা হয়েছে, তাই এটি ডিফল্ট হতে পারে না।',
            ],
            'currency_default_invalid_rate' => [
                'en' => 'Give this currency an exchange rate above 0 before making it the default.',
                'ar' => 'أدخل سعر صرف أكبر من 0 لهذه العملة قبل جعلها افتراضية.',
                'bn' => 'ডিফল্ট করার আগে এই মুদ্রার বিনিময় হার ০-এর বেশি দিন।',
            ],
            'currency_minor_unit_pair' => [
                'en' => 'Enter both minor unit names (singular and plural), or leave both blank.',
                'ar' => 'أدخل اسمي الوحدة الفرعية (المفرد والجمع) أو اترك كليهما فارغًا.',
                'bn' => 'ক্ষুদ্র এককের দুটি নামই (একবচন ও বহুবচন) লিখুন, অথবা দুটিই ফাঁকা রাখুন।',
            ],
            'currency_rate_help' => [
                'en' => 'How many units of this currency equal 1 :code, your default currency.',
                'ar' => 'عدد وحدات هذه العملة التي تساوي 1 :code، عملتك الافتراضية.',
                'bn' => 'আপনার ডিফল্ট মুদ্রার ১ :code সমান এই মুদ্রার কত একক।',
            ],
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

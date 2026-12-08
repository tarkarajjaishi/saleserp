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
        // Keep the identities introduced by 000002 so existing customer text survives.
        $messages = [
            'Please finish restoring the purchase before submitting.' => 'يرجى إكمال استعادة بيانات الشراء قبل الحفظ.',
            'Restoring your purchase lines…' => 'جارٍ استعادة أصناف الشراء…',
            'A purchase product could not be restored: :code' => 'تعذرت استعادة صنف الشراء: :code',
            'A purchase unit could not be restored for product :code' => 'تعذرت استعادة وحدة الشراء للصنف :code',
            'Keep this page open; your submitted lines are retained here.' => 'أبقِ هذه الصفحة مفتوحة؛ تم الاحتفاظ بالأصناف التي أدخلتها هنا.',
            'Retry restoring lines' => 'إعادة محاولة استعادة الأصناف',
            'You do not have permission to create products.' => 'ليس لديك صلاحية إضافة منتجات.',
            'Product details could not be loaded. Close this window and try again.' => 'تعذر تحميل بيانات المنتج. أغلق هذه النافذة وحاول مرة أخرى.',
            'Product created and added to the purchase.' => 'تم إنشاء المنتج وإضافته إلى فاتورة الشراء.',
            'The product was created, but could not be added to the purchase. Click Add to purchase to retry.' => 'تم إنشاء المنتج، لكن تعذرت إضافته إلى فاتورة الشراء. اضغط على «إضافة إلى الشراء» للمحاولة مرة أخرى.',
            'Add to purchase' => 'إضافة إلى الشراء',
            'The product could not be created. Check the details and try again.' => 'تعذر إنشاء المنتج. تحقق من البيانات وحاول مرة أخرى.',
            'Purchase lines could not be restored.' => 'تعذرت استعادة أصناف الشراء.',
            'Quantity must be greater than 0' => 'يجب أن تكون الكمية أكبر من صفر',
        ];
        $hasLegacyTranslations = Schema::hasTable('translations');

        $changed = DB::transaction(function () use ($messages, $hasLegacyTranslations) {
            $changed = ['legacy' => false, 'canonical' => false];
            if ($hasLegacyTranslations) {
                foreach ($messages as $key => $arabic) {
                    foreach (['en' => $key, 'ar' => $arabic] as $locale => $value) {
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
                foreach ($messages as $key => $arabic) {
                    $entry = ['kind' => 'group', 'namespace' => '*', 'group' => 'db', 'key' => $key];
                    $identity = ['scope' => $scope, 'locale' => $locale, 'key_hash' => PackCatalog::hash($entry)];
                    if (DB::table('localization_entries')->where($identity)->exists()) continue;

                    $value = match ($locale) { 'en' => $key, 'ar' => $arabic, default => null };
                    $legacy = $hasLegacyTranslations ? DB::table('translations')->where([
                        'locale' => $locale, 'group' => 'db', 'key' => $key,
                    ])->first() : null;
                    $customized = $legacy && $legacy->value !== $value;
                    DB::table('localization_entries')->insert($identity + $entry + [
                        'source' => $key, 'supplied_value' => $value,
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

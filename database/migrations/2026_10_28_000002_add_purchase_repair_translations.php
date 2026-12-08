<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('translations')) return;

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
        foreach ($messages as $key => $arabic) {
            foreach (['en' => $key, 'ar' => $arabic] as $locale => $value) {
                // Existing customer translations always take precedence.
                $identity = ['locale' => $locale, 'group' => 'db', 'key' => $key];
                if (!DB::table('translations')->where($identity)->exists()) {
                    DB::table('translations')->insert($identity + [
                        'value' => $value, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
        Translation::forgetCachedTranslations();
    }

    public function down(): void
    {
        // Keep translations: they may have been customized since installation.
    }
};

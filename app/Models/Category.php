<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $fillable =[

        "name", "name_2", 'image', 'icon', "parent_id", "is_active", "is_sync_disable", "woocommerce_category_id","slug","featured","page_title","short_description"
    ];

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetListCaches());
        static::deleted(fn () => static::forgetListCaches());
    }

    /**
     * Clears every cached category list: `categories_list` feeds the product
     * form dropdowns through get_active_categories(), `category_list` the
     * older callers, plus the storefront menu when Ecommerce is installed.
     */
    public static function forgetListCaches(): void
    {
        // Model events also fire where no cache is bound (plain unit tests, early boot).
        if (!app()->bound('cache')) {
            return;
        }

        cache()->forget('categories_list');
        cache()->forget('category_list');

        if (class_exists(\Modules\Ecommerce\Services\StorefrontCacheKey::class)) {
            cache()->forget(\Modules\Ecommerce\Services\StorefrontCacheKey::for('categories'));
        }
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name_2 === null || trim((string) $this->name_2) === ''
            ? (string) $this->name
            : $this->name . ' - ' . $this->name_2;
    }

    public function product()
    {
    	return $this->hasMany('App\Models\Product');
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }
}

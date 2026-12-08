<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('products') || !Schema::hasColumn('products', 'slug')) return;

        DB::table('products')->where('is_active', 1)->where('is_online', 1)
            ->where(fn ($query) => $query->whereNull('slug')->orWhere('slug', ''))
            ->select('id', 'name')->orderBy('id')->chunkById(200, function ($products): void {
                foreach ($products as $product) {
                    $base = Str::slug(html_entity_decode(strip_tags((string) $product->name))) ?: 'product';
                    $slug = $base.'-'.$product->id;
                    $suffix = 2;
                    while (DB::table('products')->where('slug', $slug)->exists()) {
                        $slug = $base.'-'.$product->id.'-'.$suffix++;
                    }
                    DB::table('products')->where('id', $product->id)->update(['slug' => $slug]);
                }
            });
    }

    public function down(): void
    {
        throw new RuntimeException('Backfilled storefront URLs cannot safely be removed after publication.');
    }
};

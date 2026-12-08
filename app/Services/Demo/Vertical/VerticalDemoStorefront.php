<?php

namespace App\Services\Demo\Vertical;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Sale;
use App\Models\User;
use App\Services\Domain\SaleDomainService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Ecommerce\Entities\DeliveryArea;
use Modules\Ecommerce\Entities\ProductReview;
use Modules\Ecommerce\Services\StorefrontCartService;
use Modules\Ecommerce\Services\StorefrontCheckoutService;
use Modules\Ecommerce\Services\StorefrontOrderService;
use Throwable;

/**
 * eCommerce storefront for the ecommerce vertical: settings, home page,
 * sliders, collections, menus, delivery areas, coupons, registered storefront
 * customers, online orders placed through StorefrontOrderService (the same
 * service as /place-order) and moved through pending, processing, delivered,
 * cancelled and returned, plus reviews and wishlists.
 */
trait VerticalDemoStorefront
{
    protected array $storeCustomers = [];   // [user_id, customer_id, name, email, phone, address, city]
    protected array $onlineOrders = [];     // planned progression per order
    protected array $completedOnline = [];
    protected array $deliveryAreaIds = [];
    protected array $couponCodes = [];

    protected function setupStorefront(): void
    {
        $spec = $this->def['features']['ecommerce'];
        $b = $this->def['business'];

        foreach ($spec['delivery_areas'] as $area) {
            $this->deliveryAreaIds[] = DeliveryArea::create($area + ['is_active' => 1, 'note' => null])->id;
        }
        foreach ($spec['coupons'] as $coupon) {
            $columns = array_flip(Schema::getColumnListing('coupons'));
            Coupon::create(array_intersect_key($coupon + ['user_id' => $this->admin->id, 'used' => 0, 'is_active' => 1,
                'expired_date' => $this->today->copy()->addMonths(3)->toDateString()], $columns));
            $this->couponCodes[] = $coupon['code'];
        }

        // Collections
        $online = collect($this->catalogue)->filter(fn ($e) => ($e['row']['type'] ?? 'standard') === 'standard');
        $ids = fn ($entries) => $entries->map(fn ($e) => $e['product']->id)->values()->implode(',');
        $collections = [
            'new-arrivals' => ['New arrivals', 'Fresh pieces for the season ahead.', $online->filter(fn ($e) => str_contains($e['row']['category'], 'apparel'))->take(-16)],
            'best-sellers' => ['Best sellers', 'The pieces our customers come back for.', $online->sortByDesc(fn ($e) => $e['row']['weight'] ?? 1)->take(16)],
            'gift-edit' => ['The gift edit', 'Beautifully packaged gifts for everyone.', $online->filter(fn ($e) => in_array($e['row']['category'], ['Coffee & tea', 'Chocolate & snacks', 'Skin care', 'Fragrance', 'Bags & accessories'], true))->take(16)],
        ];
        $collectionIds = [];
        foreach ($collections as $slug => [$name, $short, $entries]) {
            $collectionIds[$slug] = DB::table('collections')->insertGetId([
                'name' => $name, 'image' => null, 'page_title' => $name, 'short_description' => $short, 'slug' => $slug,
                'products' => $ids($entries), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Home page and widgets
        $pageId = DB::table('pages')->insertGetId([
            'page_name' => 'Home', 'description' => null, 'slug' => 'home', 'meta_title' => $b['site_title'],
            'meta_description' => 'Fashion and lifestyle pieces, delivered.', 'template' => 'home', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $categoryIds = DB::table('categories')->whereNotNull('parent_id')->where('featured', 1)->pluck('id')->implode(',');
        $brandIds = DB::table('brands')->where('is_active', 1)->pluck('id')->implode(',');
        $footwear = $this->categories['Footwear'] ?? null;
        $beauty = $this->categories['Beauty & personal care'] ?? null;
        $widgets = [
            ['name' => 'category-slider-widget', 'category_slider_title' => 'Shop by category', 'category_slider_ids' => $categoryIds, 'category_slider_loop' => 1, 'category_slider_autoplay' => 0],
            ['name' => 'product-collection-widget', 'product_collection_title' => 'New arrivals', 'product_collection_id' => $collectionIds['new-arrivals'], 'product_collection_type' => 'slider', 'product_collection_slider_loop' => 1, 'product_collection_slider_autoplay' => 1, 'product_collection_limit' => 12],
            ['name' => 'tab-product-collection-widget', 'tab_product_collection_id' => $collectionIds['best-sellers'].','.$collectionIds['gift-edit'], 'tab_product_collection_type' => 'gallery', 'tab_product_collection_limit' => 8],
            ['name' => 'product-category-widget', 'product_category_title' => 'Footwear', 'product_category_id' => $footwear, 'product_category_type' => 'gallery', 'product_category_limit' => 8],
            ['name' => 'product-category-widget', 'product_category_title' => 'Beauty & personal care', 'product_category_id' => $beauty, 'product_category_type' => 'slider', 'product_category_slider_loop' => 1, 'product_category_slider_autoplay' => 0, 'product_category_limit' => 10],
            ['name' => 'brand-slider-widget', 'brand_slider_title' => 'Our brands', 'brand_slider_ids' => $brandIds, 'brand_slider_loop' => 1, 'brand_slider_autoplay' => 1],
        ];
        $columns = Schema::getColumnListing('page_widgets');
        foreach ($widgets as $order => $widget) {
            DB::table('page_widgets')->insert(array_intersect_key($widget + [
                'page_id' => $pageId, 'order' => $order + 1, 'is_active' => 1, 'settings' => json_encode([]),
                'created_at' => now(), 'updated_at' => now(),
            ], array_flip($columns)));
        }

        // Sliders: two generated hero banners for the saved design, plus the
        // shipped demo-design banners (also copied for the default hero).
        $hex = $spec['theme_color'] ?? $b['color'];
        foreach ([['hero-1', 'The new season edit', 'Linen, knits and easy layers', 0], ['hero-2', 'Free delivery over $'.$spec['free_shipping_from'], 'On every order, every day', 1]] as [$key, $headline, $sub, $order]) {
            $file = $this->withImages ? VerticalDemoImages::banner($this->def['key'], $key, $headline, $sub, $hex) : null;
            DB::table('sliders')->insert(['title' => $headline, 'link' => url('shop'), 'image1' => $file, 'image2' => $file, 'image3' => $file,
                'order' => $order, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['electronics', 'fashion', 'grocery'] as $profile) {
            foreach (['hero' => 0, 'promo' => 1] as $kind => $order) {
                $image = "{$profile}-{$kind}.png";
                $source = public_path('modules/ecommerce/images/demo/'.$image);
                $target = public_path('frontend/images/slider/desktop/'.$image);
                if ($this->withImages && is_file($source) && !is_file($target)) {
                    @mkdir(dirname($target), 0755, true);
                    copy($source, $target);
                }
                DB::table('sliders')->insert(['title' => "demo:{$profile}:{$kind}", 'link' => url('shop'), 'image1' => $image, 'image2' => null, 'image3' => null,
                    'order' => 10 + $order, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // Top navigation menu: the root categories.
        $menuId = DB::table('menus')->insertGetId(['title' => 'Main menu', 'location' => 1, 'content' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        $tree = [];
        foreach (DB::table('categories')->whereNull('parent_id')->where('slug', '!=', 'services')->orderBy('id')->get() as $root) {
            $itemId = DB::table('menu_items')->insertGetId(['title' => $root->name, 'name' => $root->name, 'slug' => $root->slug,
                'type' => 'category', 'target' => '_self', 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
            $tree[] = ['id' => $itemId];
        }
        DB::table('menus')->where('id', $menuId)->update(['content' => json_encode([$tree])]);

        $logo = $this->withImages ? VerticalDemoImages::logo($this->def['key'], $b['initials'], $b['color']) : null;
        if ($logo) {
            @mkdir(public_path('frontend/images'), 0755, true);
            copy(public_path('logo/'.$logo), public_path('frontend/images/'.$logo));
        }
        $settings = [
            'site_title' => $b['site_title'], 'theme' => $spec['theme'] ?? 'fashion', 'theme_font' => 'Inter',
            'theme_color' => $hex, 'logo' => $logo, 'favicon' => $logo, 'store_phone' => $b['phone'], 'store_email' => $b['email'],
            'store_address' => $b['address'].', '.$b['city'], 'home_page' => $pageId, 'online_order' => 1, 'is_rtl' => 0,
            'search' => 1, 'warehouse_id' => $this->warehouses[0], 'biller_id' => 1, 'contact_form_email' => $b['email'],
            'free_shipping_from' => $spec['free_shipping_from'], 'flat_rate_shipping' => 4.99, 'active_place_order' => 1,
            'active_whatsapp_order' => 0, 'gift_card' => 0, 'sell_without_stock' => 0, 'storefront_enabled' => 1,
            'legacy_activation_review_required' => 0, 'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('ecommerce_settings')->insert(array_intersect_key($settings, array_flip(Schema::getColumnListing('ecommerce_settings'))));

        // Registered storefront customers (role 5 user linked to an active customer).
        $people = $this->def['people'];
        for ($i = 0; $i < (int) $spec['registered_customers']; $i++) {
            $name = $this->rng->pick($people['first_names']).' '.$this->rng->pick($people['last_names']);
            $email = Str::slug($name, '.').'.'.($i + 1).'@example.com';
            $phone = sprintf('+1 555 03%02d %03d', $this->rng->between(10, 99), $i + 100);
            $address = $this->rng->between(2, 140).' '.$this->rng->pick($people['streets']);
            $city = $this->rng->pick($people['cities']);
            $user = User::create(['name' => $name, 'email' => $email, 'password' => bcrypt(self::DEMO_PASSWORD), 'phone' => $phone,
                'role_id' => 5, 'is_active' => 1, 'is_deleted' => 0]);
            $customer = Customer::create(['name' => $name, 'email' => $email, 'phone_number' => $phone, 'address' => $address,
                'city' => $city, 'user_id' => $user->id, 'customer_group_id' => 1, 'type' => 'regular', 'is_active' => 1,
                'deposit' => 0, 'expense' => 0]);
            $this->storeCustomers[] = compact('name', 'email', 'phone', 'address', 'city') + ['user_id' => $user->id, 'customer_id' => $customer->id];
        }
        cache()->forget('customer_list');
    }

    protected function dailyStorefront(int $day, Carbon $date): void
    {
        $spec = $this->def['features']['ecommerce'];
        $days = (int) $this->def['history']['days'];

        // Move existing orders along.
        foreach ($this->onlineOrders as &$plan) {
            while ($plan['steps'] && $plan['steps'][0]['day'] <= $day) {
                $step = array_shift($plan['steps']);
                $this->travel($date->copy()->setTime($this->rng->between(9, 18), $this->rng->between(0, 59)));
                try {
                    $this->advanceOnlineOrder($plan, $step['to']);
                } catch (Throwable $e) {
                    $plan['steps'] = [];
                    if (count($this->notes) < 70) {
                        $this->notes[] = "Online order {$plan['id']} stopped at {$step['to']}: ".Str::limit($e->getMessage(), 150);
                    }
                }
            }
        }
        unset($plan);

        // New orders today.
        [$min, $max] = $spec['orders_per_day'];
        $weekend = in_array($date->dayOfWeekIso, [6, 7], true) ? 1.25 : 1.0;
        $count = (int) round($this->rng->between($min, $max) * $weekend * (0.85 + 0.3 * $day / max(1, $days)));
        for ($i = 0; $i < $count; $i++) {
            $at = $date->copy()->setTime($this->rng->between(7, 23), $this->rng->between(0, 59), $this->rng->between(0, 59));
            $sale = $this->placeOnlineOrder($at);
            if (!$sale) {
                continue;
            }
            // Planned progression; the newest orders stay pending or processing.
            $roll = $this->rng->float();
            $steps = [];
            if ($roll < 0.06) {
                $steps[] = ['day' => $day + $this->rng->between(0, 1), 'to' => 'cancelled'];
            } else {
                $processing = $day + $this->rng->between(0, 1);
                $shipped = $processing + 1;
                $delivered = $shipped + $this->rng->between(1, 3);
                $steps = [['day' => $processing, 'to' => 'processing'], ['day' => $shipped, 'to' => 'shipped'], ['day' => $delivered, 'to' => 'delivered']];
            }
            $steps = array_values(array_filter($steps, fn ($s) => $s['day'] < $days));
            $this->onlineOrders[] = ['id' => $sale->id, 'customer_id' => (int) $sale->customer_id, 'steps' => $steps];
        }

        if ($day === $days - 1) {
            $this->storefrontReviewsAndWishlists();
        }
    }

    protected function placeOnlineOrder(Carbon $at): ?Sale
    {
        $spec = $this->def['features']['ecommerce'];
        $this->travel($at);
        $pool = array_values(array_filter(array_keys($this->catalogue), function ($code) {
            $row = $this->catalogue[$code]['row'];

            return ($row['type'] ?? 'standard') === 'standard' && empty($row['flags']['imei']);
        }));
        $cart = app(StorefrontCartService::class);
        session()->forget('cart');
        $lines = 0;
        for ($attempt = 0, $wanted = $this->rng->between(1, 3); $attempt < 8 && $lines < $wanted; $attempt++) {
            $code = $this->rng->weightedItem($pool, fn ($c) => $this->catalogue[$c]['row']['weight'] ?? 1);
            $entry = $this->catalogue[$code];
            $productId = $entry['product']->id;
            $variantId = null;
            if (!empty($entry['variants'])) {
                $candidates = array_values(array_filter($entry['variants'], fn ($pv) => $this->available($productId, $this->warehouses[0], $pv->variant_id) >= 1));
                if (!$candidates) {
                    continue;
                }
                $variantId = $this->rng->pick($candidates)->id;
            } elseif ($this->available($productId, $this->warehouses[0]) < 1) {
                continue;
            }
            try {
                $cart->add($productId, $variantId, 1);
                $lines++;
            } catch (Throwable $e) {
                continue;
            }
        }
        if ($lines === 0) {
            return null;
        }

        $area = $this->rng->pick($this->deliveryAreaIds);
        $coupon = $this->rng->chance(0.18) ? $this->rng->pick($this->couponCodes) : null;
        $checkout = app(StorefrontCheckoutService::class);
        try {
            $quote = $checkout->quote($coupon, $area);
        } catch (Throwable $e) {
            $coupon = null;
            try {
                $quote = $checkout->quote(null, $area);
            } catch (Throwable $e) {
                $this->count('online_orders_skipped');

                return null;
            }
        }

        $registered = $this->storeCustomers && !$this->rng->chance((float) $spec['guest_share']);
        if ($registered) {
            $person = $this->rng->pick($this->storeCustomers);
            $userId = $person['user_id'];
            $customerId = $person['customer_id'];
        } else {
            // Guest checkout, as OrdersController::create does it.
            $people = $this->def['people'];
            $name = $this->rng->pick($people['first_names']).' '.$this->rng->pick($people['last_names']);
            $person = ['name' => $name, 'email' => Str::slug($name, '.').'.guest'.$this->rng->between(10, 999).'@example.com',
                'phone' => sprintf('+1 555 04%02d %03d', $this->rng->between(10, 99), $this->rng->between(100, 999)),
                'address' => $this->rng->between(2, 140).' '.$this->rng->pick($people['streets']), 'city' => $this->rng->pick($people['cities'])];
            $userId = User::firstOrCreate(['email' => 'guest@customer.com'], [
                'name' => 'Guest', 'password' => bcrypt(Str::random(24)), 'phone' => '0000000000', 'role_id' => 5,
                'is_active' => 1, 'is_deleted' => 0,
            ])->id;
            $customerId = Customer::create(['name' => $name, 'email' => $person['email'], 'phone_number' => $person['phone'],
                'address' => $person['address'], 'city' => $person['city'], 'customer_group_id' => 1, 'type' => 'regular',
                'is_active' => 1, 'deposit' => 0, 'expense' => 0])->id;
        }
        $header = ['user_id' => $userId, 'customer_id' => $customerId, 'sale_note' => null, 'payment_mode' => 'Cash on Delivery'];
        foreach (['billing', 'shipping'] as $prefix) {
            $header += [
                "{$prefix}_name" => $person['name'], "{$prefix}_email" => $person['email'], "{$prefix}_phone" => $person['phone'],
                "{$prefix}_address" => $person['address'], "{$prefix}_city" => $person['city'], "{$prefix}_state" => null,
                "{$prefix}_zip" => (string) $this->rng->between(10000, 99999), "{$prefix}_country" => 'United States',
            ];
        }

        try {
            $result = app(StorefrontOrderService::class)->create([
                'coupon_id' => $quote['coupon_id'], 'coupon_code' => $quote['coupon_code'], 'delivery_area_id' => $quote['delivery_area_id'],
            ], $header);
        } catch (Throwable $e) {
            $this->count('online_orders_skipped');
            if (count($this->notes) < 70) {
                $this->notes[] = 'Online order skipped: '.Str::limit($e->getMessage(), 150);
            }

            return null;
        } finally {
            session()->forget('cart');
        }
        $this->count($registered ? 'online_orders_registered' : 'online_orders_guest');

        return $result['sale'];
    }

    protected function advanceOnlineOrder(array $plan, string $to): void
    {
        $sale = Sale::find($plan['id']);
        if (!$sale || (int) $sale->sale_status === 3) {
            return;
        }
        if ($to === 'cancelled') {
            app(StorefrontOrderService::class)->cancelForCustomer($sale->id, $plan['customer_id']);
            $this->count('online_cancelled');

            return;
        }
        $delivery = Delivery::where('sale_id', $sale->id)->first();
        $address = trim(($sale->shipping_address ?? '').', '.($sale->shipping_city ?? ''), ', ');
        if ($to === 'processing') {
            DB::table('sales')->where('id', $sale->id)->update(['sale_status' => 5, 'updated_at' => now()]);
            Delivery::create(['reference_no' => 'DR-'.now()->format('ymd').'-'.$sale->id, 'sale_id' => $sale->id,
                'user_id' => $this->admin->id, 'address' => $address, 'status' => 1, 'note' => 'Packing']);
        } elseif ($to === 'shipped') {
            $delivery?->update(['status' => 2, 'note' => 'Out for delivery', 'delivered_by' => 'Courier',
                'tracking_code' => 'TRK'.$this->rng->between(100000, 999999)]);
        } elseif ($to === 'delivered') {
            $due = round((float) $sale->grand_total - (float) $sale->paid_amount, 2);
            if ($due > 0) {
                // Cash on delivery collected by the courier.
                app(SaleDomainService::class)->addSalePayment([
                    'sale_id' => $sale->id, 'amount' => $due, 'paying_amount' => $due, 'paid_by_id' => 1,
                    'account_id' => $this->cashAccountId, 'payment_note' => 'Cash on delivery collected',
                ], $this->admin);
            }
            DB::table('sales')->where('id', $sale->id)->update(['sale_status' => 1, 'updated_at' => now()]);
            $delivery?->update(['status' => 3, 'note' => 'Delivered', 'recieved_by' => $sale->shipping_name]);
            $this->completedOnline[] = $sale->id;
            $this->count('online_delivered');
        }
    }

    /** Return one item of a delivered online order (refund in cash). */
    protected function scenarioOnlineReturn(Carbon $at): void
    {
        $item = $this->returnableLine(($this->counters['online_returns'] ?? 0) * 3, array_slice($this->completedOnline, -40));
        if (!$item) {
            return;
        }
        $this->saleReturn($at, $item, 'Online order: customer returned the item within 30 days.');
        $this->count('online_returns');
    }

    protected function storefrontReviewsAndWishlists(): void
    {
        $texts = $this->def['features']['ecommerce']['review_texts'];
        $online = array_values(array_filter($this->catalogue, fn ($e) => ($e['row']['type'] ?? 'standard') === 'standard'));
        foreach ($this->storeCustomers as $i => $person) {
            $bought = DB::table('product_sales')->join('sales', 'sales.id', '=', 'product_sales.sale_id')
                ->where('sales.customer_id', $person['customer_id'])->where('sales.sale_status', 1)
                ->distinct()->pluck('product_sales.product_id')->take(3);
            foreach ($bought as $n => $productId) {
                if ($this->rng->chance(0.45)) {
                    continue;
                }
                $rating = (int) $this->rng->weightedKey([5 => 0.55, 4 => 0.35, 3 => 0.10]);
                $review = ProductReview::create([
                    'product_id' => $productId, 'customer_id' => $person['user_id'], 'customer_name' => $person['name'],
                    'rating' => $rating, 'review' => $this->rng->pick($texts[$rating]), 'approved' => $this->rng->chance(0.9) ? 1 : 0,
                ]);
                $review->forceFill(['created_at' => now()->subDays($this->rng->between(1, 40))])->saveQuietly();
                $this->count('reviews');
            }
            $wish = [];
            for ($k = 0, $m = $this->rng->between(1, 5); $k < $m; $k++) {
                $wish[] = $this->rng->pick($online)['product']->id;
            }
            DB::table('customers')->where('id', $person['customer_id'])->update(['wishlist' => implode(',', array_unique($wish)).',']);
            $this->count('wishlists');
        }
    }
}

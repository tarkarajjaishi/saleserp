<?php

namespace App\Console\Commands;

use App\Models\Biller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\GiftCard;
use App\Models\PosSetting;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Product_Sale;
use App\Models\Product_Warehouse;
use App\Models\ProductVariant;
use App\Models\RewardPointSetting;
use App\Models\Table;
use App\Models\Unit;
use App\Models\User;
use App\Models\Variant;
use App\Models\Warehouse;
use Database\Seeders\Tenant\TenantDatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SeedPosBrowserFixtures extends Command
{
    protected $signature = 'salepro:seed-pos-browser-fixtures';

    protected $description = 'Seed deterministic SalePro POS fixtures for the Playwright certification suite';

    public function handle(): int
    {
        $database = (string) DB::connection()->getDatabaseName();

        $isApprovedTestDatabase = str_ends_with($database, '_testing')
            || in_array($database, ['salepro_webhook_clean', 'salepro_stage_d_certification'], true);

        if (!app()->environment('testing') || !$isApprovedTestDatabase) {
            $this->error('POS browser fixtures may only run in an approved disposable database with APP_ENV=testing.');

            return self::FAILURE;
        }

        DB::transaction(function (): void {
            // Named synthetic restaurant snapshots predate accounting activation.
            // Rebuilding them is fixture setup, not an operational sale edit.
            // Keep the production cutover guard intact; this command is restricted
            // above to testing and explicitly approved disposable schemas.
            \App\Models\Sale::withoutEvents(fn () => $this->seedFixtures());
        });

        Cache::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->info('Deterministic POS browser fixtures seeded.');

        return self::SUCCESS;
    }

    private function seedFixtures(): void
    {
        DB::table('roles')->updateOrInsert(
            ['id' => 1],
            ['name' => 'Admin', 'guard_name' => 'web', 'is_active' => 1]
        );

        $adminRole = Role::findOrFail(1);
        $adminRole->givePermissionTo((new TenantDatabaseSeeder())->seedCanonicalPermissions());

        $retailA = $this->warehouse('E2E Retail Warehouse A', 'e2e-retail-a@salepro.test', 'regular');
        $retailB = $this->warehouse('E2E Retail Warehouse B', 'e2e-retail-b@salepro.test', 'regular');
        $restaurant = $this->warehouse('E2E Restaurant Warehouse', 'e2e-restaurant@salepro.test', 'restaurant');

        $admin = User::updateOrCreate(
            ['email' => 'pos-browser@salepro.test'],
            [
                'name' => 'POS Browser Admin',
                'phone' => '8801700000001',
                'password' => Hash::make('password'),
                'role_id' => 1,
                'warehouse_id' => null,
                'is_active' => 1,
                'is_deleted' => 0,
            ]
        );
        $admin->syncRoles([$adminRole]);
        $this->deletePriorDrafts($admin->id);

        $waiter = User::updateOrCreate(
            ['email' => 'pos-browser-waiter@salepro.test'],
            [
                'name' => 'E2E Waiter',
                'phone' => '8801700000002',
                'password' => Hash::make('password'),
                'role_id' => 1,
                'warehouse_id' => $restaurant->id,
                'service_staff' => 1,
                'is_active' => 1,
                'is_deleted' => 0,
            ]
        );
        $waiter->syncRoles([$adminRole]);

        $customerGroup = CustomerGroup::updateOrCreate(
            ['name' => 'E2E Customer Group'],
            ['percentage' => 0, 'is_active' => 1]
        );
        $customer = Customer::updateOrCreate(
            ['email' => 'pos-browser-customer@salepro.test'],
            [
                'customer_group_id' => $customerGroup->id,
                'name' => 'E2E Walk-in Customer',
                'phone_number' => '8801700000003',
                'address' => 'E2E Address',
                'city' => 'E2E City',
                'type' => 'regular',
                'credit_limit' => 1000,
                'deposit' => 100,
                'expense' => 0,
                'points' => 100,
                'pay_term_no' => 30,
                'pay_term_period' => 'days',
                'is_active' => 1,
            ]
        );
        $biller = Biller::updateOrCreate(
            ['email' => 'pos-browser-biller@salepro.test'],
            [
                'name' => 'E2E Biller',
                'company_name' => 'SalePro E2E',
                'phone_number' => '8801700000004',
                'address' => 'E2E Address',
                'city' => 'E2E City',
                'is_active' => 1,
            ]
        );
        // Keep the application's established base currency authoritative. A
        // previous fixture revision switched general_settings.currency to a
        // newly-created E2E currency, which made unrelated idempotency tests
        // (correctly) require an explicit non-base exchange rate.
        DB::table('currencies')->updateOrInsert(
            ['id' => 1],
            [
                'name' => 'E2E Base Currency',
                'code' => 'E2E-BASE',
                'symbol' => '$',
                'exchange_rate' => 1,
                'is_active' => 1,
            ]
        );
        $currency = Currency::findOrFail(1);
        $unit = Unit::updateOrCreate(
            ['unit_code' => 'e2e-pc'],
            ['unit_name' => 'E2E Piece', 'operator' => '*', 'operation_value' => 1, 'is_active' => 1]
        );
        $packUnit = Unit::updateOrCreate(
            ['unit_code' => 'e2e-pack'],
            [
                'unit_name' => 'E2E Pack of 2',
                'base_unit' => $unit->id,
                'operator' => '*',
                'operation_value' => 2,
                'is_active' => 1,
            ]
        );

        $staffRole = Role::firstOrCreate(['id' => 4], ['name' => 'Staff', 'guard_name' => 'web', 'is_active' => 1]);
        $staffRole->syncPermissions([
            'sales-index',
            'sale-payment-add',
            'pending_collections-create',
            'pending_collections-handover',
        ]);

        $staff = User::updateOrCreate(
            ['email' => 'pos-browser-staff@salepro.test'],
            [
                'name' => 'POS Browser Staff',
                'phone' => '8801700000005',
                'password' => Hash::make('password'),
                'role_id' => 4,
                'warehouse_id' => $retailA->id,
                'is_active' => 1,
                'is_deleted' => 0,
            ]
        );
        $staff->syncRoles([$staffRole]);

        $account = \App\Models\Account::updateOrCreate(
            ['account_no' => 'E2E-ACC-01'],
            [
                'name' => 'E2E Main Cash',
                'initial_balance' => 1000,
                'total_balance' => 1000,
                'is_default' => 1,
                'is_active' => 1,
            ]
        );

        $dueSale = \App\Models\Sale::updateOrCreate(
            ['reference_no' => 'pos-e2e-due-sale'],
            [
                'user_id' => $admin->id,
                'customer_id' => $customer->id,
                'warehouse_id' => $retailA->id,
                'biller_id' => $biller->id,
                'item' => 1,
                'total_qty' => 1,
                'total_discount' => 0,
                'total_tax' => 0,
                'total_price' => 100,
                'grand_total' => 100,
                'paid_amount' => 0,
                'payment_status' => 2,
                'sale_status' => 1,
                'currency_id' => $currency->id,
                'exchange_rate' => 1,
            ]
        );

        DB::table('general_settings')->updateOrInsert(
            ['id' => 1],
            [
                'site_title' => 'SalePro POS E2E',
                'site_logo' => 'sale pro logo 183x50 pix-01.png',
                'favicon' => 'sale pro logo 183x50 pix-01.png',
                'is_rtl' => 0,
                'currency' => $currency->id,
                'currency_position' => 'prefix',
                'staff_access' => 'all',
                'without_stock' => 'no',
                'date_format' => 'd-m-Y',
                'theme' => 'default.css',
                'modules' => 'restaurant',
                'disabled_modules' => '',
                'margin_type' => 0,
                'disable_forgot_password' => 0,
            ]
        );

        PosSetting::updateOrCreate(
            ['id' => 1],
            [
                'customer_id' => $customer->id,
                'warehouse_id' => $retailA->id,
                'biller_id' => $biller->id,
                'product_number' => 20,
                'payment_options' => 'cash,card,gift_card,deposit,points,credit',
                'keybord_active' => 0,
                'is_table' => 1,
                'play_sound' => 0,
            ]
        );

        DB::table('invoice_settings')->where('status', 1)->update(['status' => 0]);
        DB::table('invoice_settings')->updateOrInsert(
            ['template_name' => 'E2E Standard A4'],
            [
                'size' => 'a4',
                'status' => 1,
                'is_default' => 1,
                'invoice_date_format' => 'd-m-Y',
                'show_column' => json_encode([
                    'show_warehouse_info' => 1,
                    'show_bill_to_info' => 1,
                    'show_description' => 1,
                    'show_ref_number' => 1,
                    'show_customer_name' => 1,
                ]),
                'created_by' => $admin->id,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $apple = Brand::updateOrCreate(
            ['title' => 'E2E Apple'],
            ['image' => '../zummXD2dvAtI.png', 'is_active' => 1]
        );
        $otherBrand = Brand::updateOrCreate(
            ['title' => 'E2E Acme'],
            ['image' => '../zummXD2dvAtI.png', 'is_active' => 1]
        );
        $phones = Category::updateOrCreate(
            ['name' => 'E2E Phones'],
            ['slug' => 'e2e-phones', 'image' => '../zummXD2dvAtI.png', 'is_active' => 1]
        );
        $general = Category::updateOrCreate(
            ['name' => 'E2E General'],
            ['slug' => 'e2e-general', 'image' => '../zummXD2dvAtI.png', 'is_active' => 1]
        );
        $restaurantCategory = Category::updateOrCreate(
            ['name' => 'E2E Restaurant Menu'],
            ['slug' => 'e2e-restaurant-menu', 'image' => '../zummXD2dvAtI.png', 'is_active' => 1]
        );

        $products = [
            'normal' => $this->product('E2E-NORMAL-A', 'E2E Normal Product', $general, $otherBrand, $unit, false),
            'featured' => $this->product('E2E-FEATURED-A', 'E2E Featured Product', $general, $otherBrand, $unit, true),
            'iphone' => $this->product('E2E-IPHONE-A', 'E2E Apple iPhone 16 128GB', $phones, $apple, $unit, true),
            'other' => $this->product('E2E-OTHER-A', 'E2E Acme Tablet', $phones, $otherBrand, $unit, false),
            'variant' => $this->product('E2E-VARIANT-A', 'E2E Variant Phone', $phones, $apple, $unit, false),
            'imei' => $this->product('E2E-IMEI-A', 'E2E IMEI Phone', $phones, $apple, $unit, false),
            'weighted' => $this->product('2831421', 'E2E Weighted Melon', $general, $otherBrand, $unit, false),
            'unit' => $this->product('E2E-UNIT-A', 'E2E Unit Conversion Product', $general, $otherBrand, $unit, false),
            'batch' => $this->product('E2E-BATCH-A', 'E2E Batch Product', $general, $otherBrand, $unit, false),
            'combo' => $this->product('E2E-COMBO-A', 'E2E Combo Product', $general, $otherBrand, $unit, false),
            'retail_b' => $this->product('E2E-B-ONLY', 'E2E Warehouse B Product', $general, $otherBrand, $unit, true),
            'restaurant' => $this->product('E2E-R-ITEM', 'E2E Restaurant Meal', $restaurantCategory, $otherBrand, $unit, true, 'Main'),
        ];

        $restaurantKitchen = \Modules\Restaurant\Entities\Kitchens::updateOrCreate(
            ['name' => 'E2E Main Kitchen'],
            ['is_active' => 1]
        );
        $products['restaurant']->update(['kitchen_id' => $restaurantKitchen->id]);

        $products['variant']->update(['is_variant' => 1]);
        $midnight = Variant::updateOrCreate(['name' => 'E2E Midnight'], []);
        ProductVariant::updateOrCreate(
            ['product_id' => $products['variant']->id, 'variant_id' => $midnight->id],
            ['position' => 1, 'item_code' => 'E2E-VAR-MID', 'additional_price' => 2, 'qty' => 2]
        );
        $products['imei']->update(['is_imei' => 1]);
        $products['weighted']->update(['is_embeded' => 1, 'price' => 20]);
        $products['unit']->update(['sale_unit_id' => $packUnit->id]);
        $products['batch']->update(['is_batch' => 1]);
        $products['combo']->update([
            'type' => 'combo',
            'product_list' => (string) $products['normal']->id,
            'qty_list' => '1',
            'combo_unit_id' => (string) $unit->id,
        ]);

        $batch = ProductBatch::updateOrCreate(
            ['product_id' => $products['batch']->id, 'batch_no' => 'E2E-BATCH-2030'],
            ['expired_date' => '2030-12-31', 'qty' => 4]
        );

        GiftCard::updateOrCreate(
            ['card_no' => 'E2E-GIFT-100'],
            [
                'amount' => 100,
                'expense' => 0,
                'customer_id' => $customer->id,
                'user_id' => $admin->id,
                'created_by' => $admin->id,
                'expired_date' => now()->addYear()->toDateString(),
                'is_active' => 1,
            ]
        );

        RewardPointSetting::updateOrCreate(
            ['id' => 1],
            [
                'per_point_amount' => 10,
                'minimum_amount' => 10,
                'duration' => 30,
                'type' => 'days',
                'is_active' => 1,
                'redeem_amount_per_unit_rp' => 1,
                'min_order_total_for_redeem' => 1,
                'min_redeem_point' => 1,
                'max_redeem_point' => 1000,
            ]
        );

        Product_Warehouse::whereIn('product_id', collect($products)->pluck('id'))->delete();
        $this->stock($products['normal'], $retailA, 3);
        $this->stock($products['featured'], $retailA, 5);
        $this->stock($products['iphone'], $retailA, 4);
        $this->stock($products['other'], $retailA, 7);
        $this->stock($products['variant'], $retailA, 2, $midnight->id);
        $this->stock($products['imei'], $retailA, 1, null, '867530900000001');
        $this->stock($products['weighted'], $retailA, 20);
        $this->stock($products['unit'], $retailA, 8);
        $this->stock($products['batch'], $retailA, 4, null, null, $batch->id);
        $this->stock($products['retail_b'], $retailB, 6);
        $this->stock($products['restaurant'], $restaurant, 8);
        foreach ($products as $product) {
            $product->update([
                'qty' => (float) Product_Warehouse::where('product_id', $product->id)->sum('qty'),
            ]);
        }

        // This command is restricted to approved testing schemas. Keep every
        // external provider disabled and expose only the offline checkout path;
        // owner UAT must never depend on merchant credentials or customer funds.
        DB::table('external_services')->where('type', 'payment')->update([
            'active' => 0,
            'updated_at' => now(),
        ]);
        // Keep the vendor URL entitlement check scoped to this synthetic UAT
        // host. This changes fixture data only; updater/maintenance code stays
        // untouched and no production license record is reused.
        DB::table('external_services')->where('name', 'url')->update([
            'details' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: '127.0.0.1',
            'updated_at' => now(),
        ]);
        DB::table('ecommerce_settings')->updateOrInsert(
            ['id' => 1],
            [
                'site_title' => 'SalePro Final Owner UAT',
                'theme' => 'default',
                'theme_font' => 'Inter',
                'theme_color' => '#7c3aed',
                'store_phone' => '8801700000099',
                'store_email' => 'owner-uat@salepro.test',
                'store_address' => 'Synthetic UAT Store',
                'home_page' => null,
                'warehouse_id' => $retailA->id,
                'biller_id' => $biller->id,
                'online_order' => 1,
                'active_place_order' => 1,
                'active_whatsapp_order' => 0,
                'gift_card' => 1,
                'sell_without_stock' => 0,
                'storefront_enabled' => 1,
                'legacy_activation_review_required' => 0,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        DB::table('services')->updateOrInsert(['id' => 1], [
            'name' => 'Dine In', 'fulfillment_type' => 'dine_in', 'requires_table' => 1,
            'is_active' => 1, 'is_deleted' => 0,
        ]);
        DB::table('services')->updateOrInsert(['id' => 2], [
            'name' => 'Take Away', 'fulfillment_type' => 'takeaway', 'requires_table' => 0,
            'is_active' => 1, 'is_deleted' => 0,
        ]);

        $floorId = DB::table('floors')->where('name', 'E2E Dining Floor')->value('id');
        if ($floorId) {
            DB::table('floors')->where('id', $floorId)->update([
                'warehouse_id' => $restaurant->id,
                'updated_at' => now(),
            ]);
        } else {
            $floorId = DB::table('floors')->insertGetId([
                'name' => 'E2E Dining Floor',
                'warehouse_id' => $restaurant->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $tableOne = Table::updateOrCreate(
            ['name' => 'E2E Table 1', 'floor_id' => $floorId],
            ['number_of_person' => 4, 'is_active' => 1]
        );
        $tableTwo = Table::updateOrCreate(
            ['name' => 'E2E Table 2', 'floor_id' => $floorId],
            ['number_of_person' => 2, 'is_active' => 1]
        );
        $tableThree = Table::updateOrCreate(
            ['name' => 'E2E Table 3', 'floor_id' => $floorId],
            ['number_of_person' => 6, 'is_active' => 1]
        );
        $tableFour = Table::updateOrCreate(
            ['name' => 'E2E Table 4', 'floor_id' => $floorId],
            ['number_of_person' => 4, 'is_active' => 1]
        );
        DB::table('reservation')->updateOrInsert(
            ['name' => 'E2E Reserved Guest', 'table_id' => $tableTwo->id],
            [
                'phone' => '8801700000088',
                'email' => 'reserved-guest@salepro.test',
                'date' => now()->toDateString(),
                'time' => '19:00',
                'person' => 2,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        DB::table('floors')->where('id', $floorId)->update([
            'floorplan' => json_encode([
                ['id' => $tableOne->id, 'x' => 30, 'y' => 30, 'width' => 180, 'height' => 130, 'placed' => true, 'layout_version' => 2, 'shape' => 'rectangle'],
                ['id' => $tableTwo->id, 'x' => 240, 'y' => 30, 'width' => 160, 'height' => 130, 'placed' => true, 'layout_version' => 2, 'shape' => 'round'],
                ['id' => $tableThree->id, 'x' => 430, 'y' => 30, 'width' => 200, 'height' => 130, 'placed' => true, 'layout_version' => 2, 'shape' => 'rectangle'],
                ['id' => $tableFour->id, 'x' => 660, 'y' => 30, 'width' => 180, 'height' => 130, 'placed' => true, 'layout_version' => 2, 'shape' => 'rectangle'],
            ]),
            'updated_at' => now(),
        ]);

        $restaurantSale = \App\Models\Sale::updateOrCreate(
            ['reference_no' => 'pos-e2e-restaurant-open'],
            [
                'user_id' => $admin->id,
                'customer_id' => $customer->id,
                'warehouse_id' => $restaurant->id,
                'biller_id' => $biller->id,
                'item' => 1,
                'total_qty' => 1,
                'total_discount' => 0,
                'total_tax' => 0,
                'total_price' => 18,
                'grand_total' => 18,
                'paid_amount' => 0,
                'payment_status' => 1,
                'sale_status' => 5,
                'currency_id' => $currency->id,
                'exchange_rate' => 1,
                'service_id' => 1,
                'table_id' => $tableOne->id,
                'waiter_id' => $waiter->id,
                'pos_workflow' => 'restaurant',
                'staff_note' => 'Allergy: sesame. Serve sauce on the side.',
                'created_at' => now()->subMinutes(18),
                'updated_at' => now()->subMinutes(8),
            ]
        );
        // Keep the controlled Restaurant browser order deterministic across
        // repeated certification runs. C5 intentionally appends course lines,
        // receipts, journals and transfer audits, so remove only artifacts tied
        // to this named fixture before rebuilding its canonical first course.
        $fixtureLineIds = DB::table('product_sales')->where('sale_id', $restaurantSale->id)->pluck('id');
        if ($fixtureLineIds->isNotEmpty()) {
            if (Schema::hasTable('product_sale_modifiers')) {
                DB::table('product_sale_modifiers')->whereIn('product_sale_id', $fixtureLineIds)->delete();
            }
            if (Schema::hasTable('sale_import_cost_allocations')) {
                DB::table('sale_import_cost_allocations')->whereIn('product_sale_id', $fixtureLineIds)->delete();
            }
            DB::table('product_sales')->whereIn('id', $fixtureLineIds)->delete();
        }
        $fixturePaymentIds = DB::table('payments')->where('sale_id', $restaurantSale->id)->pluck('id');
        if (Schema::hasTable('journal_entries')) {
            DB::table('journal_entries')->where(function ($query) use ($restaurantSale, $fixturePaymentIds) {
                $query->where(fn ($saleQuery) => $saleQuery->where('source_type', \App\Models\Sale::class)->where('source_id', $restaurantSale->id));
                if ($fixturePaymentIds->isNotEmpty()) {
                    $query->orWhere(fn ($paymentQuery) => $paymentQuery->where('source_type', \App\Models\Payment::class)->whereIn('source_id', $fixturePaymentIds));
                }
            })->delete();
        }
        DB::table('payments')->whereIn('id', $fixturePaymentIds)->delete();
        if (Schema::hasTable('sale_command_receipts')) DB::table('sale_command_receipts')->where('sale_id', $restaurantSale->id)->delete();
        if (Schema::hasTable('restaurant_table_transfers')) DB::table('restaurant_table_transfers')->where('sale_id', $restaurantSale->id)->delete();
        $restaurantLine = Product_Sale::updateOrCreate(
            ['sale_id' => $restaurantSale->id, 'product_id' => $products['restaurant']->id],
            [
                'qty' => 1,
                'return_qty' => 0,
                'sale_unit_id' => $unit->id,
                'net_unit_price' => 18,
                'discount' => 0,
                'tax_rate' => 0,
                'tax' => 0,
                'total' => 18,
                'kitchen_status' => 1,
            ]
        );
        $modifierGroup = \Modules\Restaurant\Entities\ModifierGroup::updateOrCreate(
            ['name' => 'E2E Cooking preference'],
            ['selection_type' => 'single', 'min_selection' => 0, 'max_selection' => 1, 'is_required' => 0, 'sort_order' => 1, 'is_active' => 1]
        );
        $modifier = \Modules\Restaurant\Entities\Modifier::updateOrCreate(
            ['modifier_group_id' => $modifierGroup->id, 'name' => 'Extra spicy'],
            ['price_adjustment' => 0, 'sort_order' => 1, 'is_active' => 1]
        );
        DB::table('product_sale_modifiers')->updateOrInsert(
            ['product_sale_id' => $restaurantLine->id, 'modifier_group_id' => $modifierGroup->id, 'modifier_id' => $modifier->id],
            ['modifier_group_name' => $modifierGroup->name, 'modifier_name' => $modifier->name, 'qty' => 1, 'price_adjustment' => 0, 'created_at' => now(), 'updated_at' => now()]
        );

        $secondRestaurantSale = \App\Models\Sale::updateOrCreate(
            ['reference_no' => 'pos-e2e-restaurant-second'],
            [
                'user_id' => $admin->id, 'customer_id' => $customer->id,
                'warehouse_id' => $restaurant->id, 'biller_id' => $biller->id,
                'item' => 1, 'total_qty' => 2, 'total_discount' => 0, 'total_tax' => 0,
                'total_price' => 36, 'grand_total' => 36, 'paid_amount' => 0,
                'payment_status' => 1, 'sale_status' => 5,
                'currency_id' => $currency->id, 'exchange_rate' => 1,
                'service_id' => 1, 'table_id' => $tableThree->id, 'waiter_id' => $waiter->id,
                'pos_workflow' => 'restaurant', 'created_at' => now()->subMinutes(7), 'updated_at' => now(),
            ]
        );
        Product_Sale::updateOrCreate(
            ['sale_id' => $secondRestaurantSale->id, 'product_id' => $products['restaurant']->id],
            [
                'qty' => 2, 'return_qty' => 0, 'sale_unit_id' => $unit->id,
                'net_unit_price' => 18, 'discount' => 0, 'tax_rate' => 0,
                'tax' => 0, 'total' => 36, 'kitchen_status' => 0,
            ]
        );

        $takeawaySale = \App\Models\Sale::updateOrCreate(
            ['reference_no' => 'pos-e2e-restaurant-takeaway'],
            [
                'user_id' => $admin->id, 'customer_id' => $customer->id,
                'warehouse_id' => $restaurant->id, 'biller_id' => $biller->id,
                'item' => 1, 'total_qty' => 1, 'total_discount' => 0, 'total_tax' => 0,
                'total_price' => 18, 'grand_total' => 18, 'paid_amount' => 0,
                'payment_status' => 1, 'sale_status' => 5,
                'currency_id' => $currency->id, 'exchange_rate' => 1,
                'service_id' => 2, 'table_id' => null, 'waiter_id' => null,
                'pos_workflow' => 'restaurant', 'created_at' => now()->subMinutes(4), 'updated_at' => now(),
            ]
        );
        Product_Sale::updateOrCreate(
            ['sale_id' => $takeawaySale->id, 'product_id' => $products['restaurant']->id],
            [
                'qty' => 1, 'return_qty' => 0, 'sale_unit_id' => $unit->id,
                'net_unit_price' => 18, 'discount' => 0, 'tax_rate' => 0,
                'tax' => 0, 'total' => 18, 'kitchen_status' => 0,
            ]
        );

        // The synthetic fixtures intentionally include historical sales. Cut
        // accounting over only after those rows exist so subsequent POS and
        // Ecommerce UAT transactions exercise the production posting path.
        $activation = app(\App\Services\AccountingActivationService::class);
        if (!$activation->getConfig()->enabled) {
            $activation->activate('existing_business', true, true);
        }

        Cache::put('currency_list', Currency::where('is_active', 1)->get());
        Cache::put('categories_list', Category::where('is_active', 1)->get());
        Cache::forget(\Modules\Ecommerce\Services\StorefrontCacheKey::for('setting'));
    }

    private function warehouse(string $name, string $email, string $posType): Warehouse
    {
        return Warehouse::updateOrCreate(
            ['name' => $name],
            [
                'phone' => '8801700000099',
                'email' => $email,
                'address' => 'E2E Address',
                'pos_type' => $posType,
                'is_active' => 1,
            ]
        );
    }

    private function product(
        string $code,
        string $name,
        Category $category,
        Brand $brand,
        Unit $unit,
        bool $featured,
        ?string $menuType = null
    ): Product {
        return Product::updateOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'slug' => Str::slug($name),
                'type' => 'standard',
                'barcode_symbology' => 'C128',
                'brand_id' => $brand->id,
                'category_id' => $category->id,
                'unit_id' => $unit->id,
                'purchase_unit_id' => $unit->id,
                'sale_unit_id' => $unit->id,
                'cost' => 5,
                'price' => 10,
                'qty' => 0,
                'alert_quantity' => 1,
                'featured' => $featured,
                'is_online' => 1,
                'menu_type' => $menuType,
                'is_active' => 1,
                'image' => '../zummXD2dvAtI.png',
            ]
        );
    }

    private function stock(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        ?int $variantId = null,
        ?string $imeiNumber = null,
        ?int $batchId = null
    ): void
    {
        Product_Warehouse::create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'variant_id' => $variantId,
            'imei_number' => $imeiNumber,
            'product_batch_id' => $batchId,
            'qty' => $quantity,
            'price' => $product->price,
        ]);
    }

    private function deletePriorDrafts(int $userId): void
    {
        $draftIds = DB::table('sales')
            ->where('user_id', $userId)
            ->where('sale_status', 3)
            ->pluck('id');

        if ($draftIds->isEmpty()) {
            return;
        }

        foreach (['product_sales', 'payments', 'deliveries'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn('sale_id', $draftIds)->delete();
            }
        }

        DB::table('sales')->whereIn('id', $draftIds)->delete();
    }
}

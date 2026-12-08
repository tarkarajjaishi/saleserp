<?php

namespace App\Services\Demo\Vertical;

use App\Models\Account;
use App\Models\Biller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Product_Sale;
use App\Models\Product_Warehouse;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\Roles;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\Unit;
use App\Models\User;
use App\Models\Variant;
use App\Models\Warehouse;
use App\Services\AccountingActivationService;
use App\Services\AccountingService;
use App\Services\CustomerDepositService;
use App\Services\Domain\AdjustmentDomainService;
use App\Services\Domain\ExchangeDomainService;
use App\Services\Domain\PurchaseDomainService;
use App\Services\Domain\ReturnDomainService;
use App\Services\Domain\ReturnPurchaseDomainService;
use App\Services\Domain\SaleDomainService;
use App\Services\Domain\TransferDomainService;
use App\Services\ModuleAccessService;
use App\Services\PaymentAccountService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role as SpatieRole;
use Throwable;

/**
 * Builds one vertical demo business on an already migrated and seeded
 * database: settings, modules, catalogue, people, then about 90 days of
 * history created through the application's own domain services, so stock,
 * journals, reports and the dashboard agree as they would for a real shop.
 *
 * Each history transaction runs with Carbon's test clock set to its own
 * moment, so created_at, payment and journal dates are all naturally in the
 * past. History is relative to the build date ("as of" yesterday).
 */
class VerticalDemoBuilder
{
    use VerticalDemoFeatures;
    use VerticalDemoStorefront;

    public const DEMO_PASSWORD = 'SaleProDemo#2026';

    protected array $def;
    protected VerticalDemoRandom $rng;
    protected Carbon $today;
    protected Carbon $start;
    protected User $admin;
    protected ?\Closure $logger = null;

    /** @var array<string, array> code => [product, row, unit, purchase_unit, tax_rate, variants] */
    protected array $catalogue = [];
    protected array $warehouses = [];
    protected array $customers = [];      // ['id','name','credit','deposit']
    protected array $suppliers = [];      // ['id','company','brands']
    protected array $units = [];          // code => Unit
    protected array $taxes = [];          // name => Tax
    protected array $categories = [];
    protected array $brands = [];
    protected int $cashAccountId;
    protected int $bankAccountId;
    protected array $counters = [];
    protected array $creditSales = [];
    protected array $paidSales = [];
    protected array $purchasesMade = [];
    protected array $notes = [];
    protected ?int $kitchenId = null;
    protected ?float $clockStart = null;
    protected bool $withImages = true;
    /** Near-expiry and expired demo batches, kept off the sales shelf so they stay visible. */
    protected array $heldBatches = [];

    public function onLog(callable $logger): static
    {
        $this->logger = \Closure::fromCallable($logger);

        return $this;
    }

    public function build(array $definition, array $options = []): array
    {
        $startedAt = microtime(true);
        $this->def = $definition;
        $this->withImages = (bool) ($options['images'] ?? true);
        $this->rng = new VerticalDemoRandom((int) $definition['seed']);
        $this->today = Carbon::parse($options['as_of'] ?? Carbon::now()->toDateString())->startOfDay();
        $days = (int) $definition['history']['days'];
        $this->start = $this->today->copy()->subDays($days);

        try {
            $this->travel($this->start->copy()->subDay()->setTime(8, 0));
            $this->prepareAdmin();
            $this->log('Business settings and modules');
            $this->configureBusiness();
            $this->configureModules();
            $this->createReferenceData();
            $this->createWarehouses();
            $this->log('Accounts and accounting activation');
            $this->createAccountsAndActivateAccounting();
            $this->createPeople();
            $this->createUsersAndRoles();
            $this->log('Catalogue ('.count($definition['products']).' products)');
            $this->prepareFeatures();
            $this->createProducts();
            $this->setupFeatures();
            $this->verticalSetup();
            $this->log('Opening stock purchases');
            $this->travel($this->start->copy()->subDay()->setTime(10, 0));
            $this->openingPurchases();
            $this->openingDeposits();
            $this->log("History: {$days} days");
            $this->runHistory();
        } finally {
            Carbon::setTestNow();
        }

        $this->clearCaches();

        return [
            'vertical' => $definition['key'],
            'as_of' => $this->today->toDateString(),
            'history_from' => $this->start->toDateString(),
            'seconds' => round(microtime(true) - $startedAt, 1),
            'counters' => $this->counters,
            'notes' => $this->notes,
        ];
    }

    // ------------------------------------------------------------------
    // Setup
    // ------------------------------------------------------------------

    protected function prepareAdmin(): void
    {
        $key = $this->def['key'];
        $admin = User::where('role_id', 1)->orderBy('id')->first();
        if (!$admin) {
            throw new RuntimeException('The seeded admin user is missing; run migrate --seed first.');
        }
        $admin->forceFill([
            'name' => 'admin',
            'email' => "admin@{$key}.demo.example",
            'password' => bcrypt(self::DEMO_PASSWORD),
            'company_name' => $this->def['business']['company_name'],
            'phone' => '+1 555 0100 001',
            'is_active' => true,
            'is_deleted' => false,
        ])->save();
        $this->admin = $admin->fresh();
        Auth::login($this->admin);
    }

    protected function configureBusiness(): void
    {
        $b = $this->def['business'];
        DB::table('currencies')->where('id', 1)->update([
            'name' => $b['currency']['name'], 'code' => $b['currency']['code'],
            'symbol' => $b['currency']['symbol'] ?? null, 'exchange_rate' => 1,
        ]);

        $logo = $this->withImages ? VerticalDemoImages::logo($this->def['key'], $b['initials'], $b['color']) : null;
        $settings = [
            'site_title' => $b['site_title'],
            'company_name' => $b['company_name'],
            'currency' => 1,
            'currency_position' => 'prefix',
            'date_format' => $b['date_format'] ?? 'd-m-Y',
            'staff_access' => 'all',
            'without_stock' => 'no',
        ];
        if ($logo) {
            $settings['site_logo'] = $logo;
        }
        foreach (['vat_registration_number' => $b['vat_number'] ?? null, 'is_payment_approval_required' => 0] as $column => $value) {
            if (Schema::hasColumn('general_settings', $column)) {
                $settings[$column] = $value;
            }
        }
        DB::table('general_settings')->where('id', DB::table('general_settings')->max('id'))->update($settings);

        $size = $b['invoice_size'] ?? '80mm';
        // The seeded templates say "SalePro" in the receipt header; use the business's own details.
        DB::table('invoice_settings')->update(array_intersect_key([
            'status' => 0, 'is_default' => 0,
            'prefix' => strtolower($b['initials'] ?? 'inv'),
            'header_text' => !empty($b['vat_number']) ? 'VAT no. '.$b['vat_number'] : $b['company_name'],
            'primary_color' => $b['color'] ?? '#5643d2',
        ], array_flip(Schema::getColumnListing('invoice_settings'))));
        DB::table('invoice_settings')->where('size', $size)->limit(1)->update(['status' => 1, 'is_default' => 1]);

        $pos = ['customer_id' => 1, 'biller_id' => 1, 'warehouse_id' => 1];
        foreach ([
            'invoice_option' => $size === 'a4' ? 'A4' : 'thermal',
            'thermal_invoice_size' => $size === '58mm' ? '58' : '80',
            'cash_register' => 0,
            'is_table' => ($this->def['pos']['pos_type'] ?? 'regular') === 'regular' ? 0 : 1,
        ] as $column => $value) {
            if (Schema::hasColumn('pos_setting', $column)) {
                $pos[$column] = $value;
            }
        }
        DB::table('pos_setting')->update($pos);

        Biller::whereKey(1)->update([
            'name' => $b['biller_name'] ?? ($b['site_title'].' counter'),
            'company_name' => $b['company_name'],
            'email' => $b['email'],
            'phone_number' => $b['phone'],
            'address' => $b['address'],
            'city' => $b['city'],
            'vat_number' => $b['vat_number'] ?? null,
        ]);
        DB::table('customers')->where('id', 1)->update(['name' => 'Walk-in Customer', 'type' => 'walkin']);

        if (!empty($this->def['loyalty'])) {
            DB::table('reward_point_settings')->delete();
            DB::table('reward_point_settings')->insert(array_merge([
                'per_point_amount' => 10, 'minimum_amount' => 5, 'duration' => 12, 'type' => 'months',
                'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ], array_intersect_key($this->def['loyalty'], array_flip(Schema::getColumnListing('reward_point_settings')))));
        }
    }

    protected function configureModules(): void
    {
        app(ModuleAccessService::class)->setBusinessEnabledModules($this->def['modules'] ?? []);
        // Keep the legacy module list in step (the QR catalogue and a few
        // restaurant paths still read it); it is not an access gate in core.
        DB::table('general_settings')->where('id', DB::table('general_settings')->max('id'))
            ->update(['modules' => implode(',', $this->def['modules'] ?? [])]);
        cache()->forget('general_setting');
    }

    protected function createReferenceData(): void
    {
        foreach ($this->def['taxes'] ?? [] as $tax) {
            $this->taxes[$tax['name']] = Tax::firstOrCreate(['name' => $tax['name']], ['rate' => $tax['rate'], 'is_active' => true]);
        }
        foreach ($this->def['units'] ?? [['code' => 'pc', 'name' => 'Piece']] as $unit) {
            $base = isset($unit['base']) ? $this->units[$unit['base']]->id : null;
            $model = Unit::where('unit_code', $unit['code'])->first();
            $attributes = [
                'unit_name' => $unit['name'], 'base_unit' => $base,
                'operator' => $unit['operator'] ?? '*', 'operation_value' => $unit['value'] ?? 1, 'is_active' => true,
            ];
            if ($model) {
                $model->update($attributes);
            } else {
                $model = Unit::create(['unit_code' => $unit['code']] + $attributes);
            }
            $this->units[$unit['code']] = $model->fresh();
        }
        foreach ($this->def['customer_groups'] ?? [['name' => 'General', 'percentage' => 0]] as $i => $group) {
            if ($i === 0) {
                CustomerGroup::whereKey(1)->update(['name' => $group['name'], 'percentage' => $group['percentage'], 'is_active' => true]);
                continue;
            }
            CustomerGroup::firstOrCreate(['name' => $group['name']], ['percentage' => $group['percentage'], 'is_active' => true]);
        }
        // An explicit category tree (slugs, parents) for storefront verticals.
        foreach ($this->def['categories'] ?? [] as $category) {
            $attributes = ['is_active' => true, 'slug' => $category['slug'] ?? Str::slug($category['name']),
                'parent_id' => isset($category['parent']) ? $this->categories[$category['parent']] : null,
                'featured' => !empty($category['featured']) ? 1 : 0];
            if ($this->withImages && $this->storefront()) {
                $image = VerticalDemoImages::category($this->def['key'], $attributes['slug'], $category['name']);
                if ($image) {
                    $attributes['image'] = $image;
                    $attributes['icon'] = $image;
                }
            }
            $this->categories[$category['name']] = Category::updateOrCreate(['name' => $category['name']], $attributes)->id;
        }
        foreach ($this->def['products'] as $row) {
            $this->categories[$row['category']] ??= Category::firstOrCreate(['name' => $row['category']], ['is_active' => true])->id;
            if (!empty($row['brand']) && !isset($this->brands[$row['brand']])) {
                $brand = ['is_active' => true];
                if ($this->storefront()) {
                    $brand['slug'] = Str::slug($row['brand']);
                    $brand['image'] = $this->withImages ? VerticalDemoImages::brand($this->def['key'], $row['brand']) : null;
                }
                $this->brands[$row['brand']] = Brand::firstOrCreate(['title' => $row['brand']], $brand)->id;
            }
        }
    }

    protected function createWarehouses(): void
    {
        $posType = $this->def['pos']['pos_type'] ?? 'regular';
        foreach ($this->def['warehouses'] as $i => $wh) {
            $attributes = ['name' => $wh['name'], 'address' => $wh['address'], 'phone' => $wh['phone'] ?? null,
                'email' => $wh['email'] ?? null, 'is_active' => true];
            if (Schema::hasColumn('warehouses', 'pos_type')) {
                $attributes['pos_type'] = $wh['pos_type'] ?? $posType;
            }
            if ($i === 0) {
                Warehouse::whereKey(1)->update($attributes);
                $model = Warehouse::find(1);
            } else {
                $model = Warehouse::create($attributes);
            }
            $this->warehouses[] = $model->id;
        }
        cache()->forget('warehouse_list');
    }

    protected function createAccountsAndActivateAccounting(): void
    {
        $b = $this->def['business'];
        $cash = Account::find(1);
        $opening = $this->def['opening_balances'] ?? ['cash' => 1500, 'bank' => 60000];
        $cash->update([
            'name' => 'Cash in hand', 'account_no' => 'CASH-001',
            'initial_balance' => $opening['cash'], 'total_balance' => $opening['cash'],
            'is_default' => 1, 'is_active' => true,
        ]);
        $bank = Account::firstOrCreate(['account_no' => 'BANK-001'], [
            'name' => ($b['bank_name'] ?? 'Harbourline Bank').' business account',
            'initial_balance' => $opening['bank'], 'total_balance' => $opening['bank'],
            'is_default' => 0, 'is_active' => true, 'is_payment' => true,
        ]);
        $this->cashAccountId = (int) $cash->id;
        $this->bankAccountId = (int) $bank->id;

        $activator = app(AccountingActivationService::class);
        if (!$activator->getConfig()->enabled) {
            // Opening cash and bank are posted against opening equity.
            $activator->activate('existing_business', true, true);
        }
        foreach ([$cash, $bank] as $account) {
            app(PaymentAccountService::class)->ensureMapping($account->fresh());
        }
    }

    protected function createPeople(): void
    {
        $people = $this->def['people'];
        $used = [];
        $nextName = function () use ($people, &$used): string {
            for ($i = 0; $i < 500; $i++) {
                $name = $this->rng->pick($people['first_names']).' '.$this->rng->pick($people['last_names']);
                if (!isset($used[$name])) {
                    $used[$name] = true;

                    return $name;
                }
            }
            throw new RuntimeException('Ran out of unique demo names.');
        };
        $address = fn () => $this->rng->between(2, 140).' '.$this->rng->pick($people['streets']);
        $groups = CustomerGroup::pluck('id', 'name');
        $phoneSeq = 200;

        $this->customers[] = ['id' => 1, 'name' => 'Walk-in Customer', 'credit' => false, 'deposit' => 0, 'walkin' => true];
        foreach ($this->def['customers'] as $spec) {
            for ($i = 0, $count = $spec['count'] ?? 1; $i < $count; $i++) {
                $name = isset($spec['name']) && $count === 1 ? $spec['name'] : $nextName();
                $used[$name] = true;
                $slug = Str::slug($name, '.');
                $customer = Customer::create([
                    'customer_group_id' => $groups[$spec['group'] ?? 'General'] ?? 1,
                    'name' => $name,
                    'company_name' => $spec['company'] ?? null,
                    'email' => "{$slug}@example.com",
                    'phone_number' => sprintf('+1 555 01%02d %03d', $this->rng->between(10, 99), $phoneSeq++),
                    'type' => 'regular',
                    'address' => $address(),
                    'city' => $this->rng->pick($people['cities']),
                    'credit_limit' => !empty($spec['credit']) ? ($spec['credit_limit'] ?? 4000) : null,
                    'is_active' => true,
                    'deposit' => 0,
                    'expense' => 0,
                ]);
                $this->customers[] = [
                    'id' => $customer->id, 'name' => $name, 'credit' => !empty($spec['credit']),
                    'deposit' => (float) ($spec['deposit'] ?? 0), 'walkin' => false,
                ];
            }
        }
        cache()->forget('customer_list');

        foreach ($this->def['suppliers'] as $spec) {
            $contact = $nextName();
            $supplier = Supplier::create([
                'name' => $contact,
                'company_name' => $spec['company'],
                'email' => Str::slug($spec['company'], '.').'@example.com',
                'phone_number' => sprintf('+1 555 02%02d %03d', $this->rng->between(10, 99), $phoneSeq++),
                'address' => $address(),
                'city' => $this->rng->pick($people['cities']),
                'is_active' => true,
            ]);
            $this->suppliers[] = ['id' => $supplier->id, 'company' => $spec['company'], 'brands' => $spec['brands'] ?? [],
                'categories' => $spec['categories'] ?? [], 'credit' => !empty($spec['credit'])];
        }
    }

    protected function createUsersAndRoles(): void
    {
        $key = $this->def['key'];
        $ownerPermissions = DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('role_has_permissions.role_id', 1)->pluck('permissions.name')->all();
        $managerExcluded = '/^(role|users|general_setting|backup|mail_setting|sms_setting|pos_setting|hrm_setting|reward_point_setting|create_sms|empty_database|addons|module\.)/';
        $managerPermissions = array_values(array_filter($ownerPermissions, fn ($p) => !preg_match($managerExcluded, $p)));
        $cashierPermissions = array_values(array_filter($ownerPermissions, fn ($p) => preg_match(
            '/^(sales-(index|add)|sale-payment-(index|add)|returns-(index|add)|customers-(index|add)|products-index|print_barcode|gift_card|coupon|today_sale|today_profit|cash_register|delivery|pos|price_edit_in_sale|cart-product-update|repair|restaurant|sale-exchange)/',
            $p
        )));
        foreach ($this->def['modules'] ?? [] as $module) {
            $managerPermissions[] = 'module.'.$module.'.access';
            $cashierPermissions[] = 'module.'.$module.'.access';
        }

        $roles = [];
        foreach (['Manager' => $managerPermissions, 'Cashier' => $cashierPermissions] as $name => $permissions) {
            $role = Roles::firstOrCreate(['name' => $name], ['description' => "Demo {$name}", 'guard_name' => 'web', 'is_active' => 1]);
            $existing = DB::table('permissions')->whereIn('name', array_unique($permissions))->where('guard_name', 'web')->pluck('name')->all();
            SpatieRole::findById($role->id, 'web')->syncPermissions($existing);
            $roles[$name] = $role->id;
            app(\App\Services\PermissionService::class)->clearRolePermissionsCache($role->id);
        }

        $users = [
            ['name' => 'owner', 'email' => "owner@{$key}.demo.example", 'role_id' => 2, 'warehouse_id' => null, 'biller_id' => null],
            ['name' => 'manager', 'email' => "manager@{$key}.demo.example", 'role_id' => $roles['Manager'], 'warehouse_id' => $this->warehouses[0], 'biller_id' => 1],
            ['name' => 'cashier', 'email' => "cashier@{$key}.demo.example", 'role_id' => $roles['Cashier'], 'warehouse_id' => $this->warehouses[0], 'biller_id' => 1],
        ];
        foreach ($users as $i => $user) {
            User::create($user + [
                'password' => bcrypt(self::DEMO_PASSWORD), 'phone' => sprintf('+1 555 0100 %03d', $i + 2),
                'company_name' => $this->def['business']['company_name'], 'is_active' => true, 'is_deleted' => false,
                'service_staff' => ($this->def['pos']['pos_type'] ?? 'regular') !== 'regular' && $user['name'] !== 'owner' ? 1 : 0,
            ]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        cache()->forget('permissions');
    }

    protected function createProducts(): void
    {
        $promoStart = $this->today->copy()->subDays(12)->toDateString();
        $promoEnd = $this->today->copy()->addDays(18)->toDateString();
        $deferred = [];
        foreach ($this->def['products'] as $row) {
            if (($row['type'] ?? 'standard') === 'combo') {
                $deferred[] = $row;
                continue;
            }
            $this->createProduct($row, $promoStart, $promoEnd);
        }
        foreach ($deferred as $row) {
            $this->createProduct($row, $promoStart, $promoEnd);
        }
        cache()->forget('product_list');
        cache()->forget('product_list_with_variant');
    }

    protected function createProduct(array $row, string $promoStart, string $promoEnd): void
    {
        $flags = $row['flags'] ?? [];
        $type = $row['type'] ?? 'standard';
        $unit = $this->units[$row['unit'] ?? 'pc'] ?? throw new RuntimeException("Unknown unit for {$row['code']}");
        $purchaseUnit = $this->units[$row['purchase_unit'] ?? ($row['unit'] ?? 'pc')];
        $tax = isset($row['tax']) ? $this->taxes[$row['tax']] : null;
        $image = $this->withImages ? VerticalDemoImages::product($this->def['key'], $row['code'], $row['name'], $row['category'],
            $this->storefront() ? ['large' => 640, 'medium' => 320, 'xlarge' => 900, 'small' => 100] : ['small' => 100]) : null;

        $attributes = [
            'name' => $row['name'], 'code' => $row['code'], 'type' => $type,
            'barcode_symbology' => !empty($flags['embedded']) ? 'EAN13' : 'C128',
            'brand_id' => !empty($row['brand']) ? $this->brands[$row['brand']] : null,
            'category_id' => $this->categories[$row['category']],
            'unit_id' => $unit->id, 'purchase_unit_id' => $purchaseUnit->id, 'sale_unit_id' => $unit->id,
            'cost' => $row['cost'], 'price' => $row['price'], 'qty' => 0,
            'alert_quantity' => $row['alert'] ?? null,
            'tax_id' => $tax?->id, 'tax_method' => 1,
            'image' => $image ?? 'zummXD2dvAtI.png',
            'product_details' => $row['details'] ?? null,
            'featured' => !empty($flags['featured']) ? 1 : 0,
            'is_batch' => !empty($flags['batch']) ? 1 : 0,
            'is_imei' => !empty($flags['imei']) ? 1 : 0,
            'is_embeded' => !empty($flags['embedded']) ? 1 : 0,
            'is_active' => true,
            // Ingredients stay in stock but off the POS and the public QR menu.
            'is_sellable' => empty($flags['not_for_sale']),
        ];
        if (!empty($flags['warranty'])) {
            [$attributes['warranty'], $attributes['warranty_type']] = $flags['warranty'];
        }
        if (!empty($flags['promo'])) {
            $attributes += ['promotion' => 1, 'promotion_price' => $flags['promo'], 'starting_date' => $promoStart, 'last_date' => $promoEnd];
        }
        if (!empty($flags['kitchen']) && $this->kitchenId) {
            $attributes['kitchen_id'] = $this->kitchenId;
        }
        if ($this->storefront()) {
            $attributes += [
                'is_online' => in_array($type, ['standard', 'combo'], true) ? 1 : 0,
                'slug' => Str::slug($row['name']).'-'.strtolower($row['code']),
                'short_description' => $row['short'] ?? null,
                'product_details' => $row['details'] ?? ($row['short'] ?? null),
                'tags' => strtolower($row['category']).','.strtolower((string) ($row['brand'] ?? '')),
                'meta_title' => $row['name'],
                'meta_description' => $row['short'] ?? $row['name'],
            ];
        }
        if (in_array($type, ['service', 'digital'], true) && Schema::hasColumn('products', 'track_inventory')) {
            $attributes['track_inventory'] = 0;
        }

        $variants = [];
        if (!empty($row['variants'])) {
            $attributes['is_variant'] = 1;
            $attributes['variant_option'] = json_encode(array_keys($row['variants']['options']));
            $attributes['variant_value'] = json_encode(array_map(fn ($v) => implode(',', $v), array_values($row['variants']['options'])));
        }
        if ($type === 'combo') {
            $ids = $qtys = $prices = [];
            $cost = 0;
            foreach ($row['components'] as [$code, $qty]) {
                $component = $this->catalogue[$code] ?? throw new RuntimeException("Combo {$row['code']} needs {$code}");
                $ids[] = $component['product']->id;
                $qtys[] = $qty;
                $prices[] = $component['row']['price'];
                $cost += $component['row']['cost'] * $qty;
            }
            $attributes += ['product_list' => implode(',', $ids), 'qty_list' => implode(',', $qtys), 'price_list' => implode(',', $prices)];
            $attributes['cost'] = round($cost, 2);
            $attributes['purchase_unit_id'] = $attributes['sale_unit_id'] = $attributes['unit_id'];
        }

        $product = Product::create($attributes);

        if (!empty($row['variants'])) {
            $combos = [[]];
            foreach ($row['variants']['options'] as $values) {
                $next = [];
                foreach ($combos as $combo) {
                    foreach ($values as $value) {
                        $next[] = array_merge($combo, [$value]);
                    }
                }
                $combos = $next;
            }
            foreach ($combos as $position => $combo) {
                $name = implode('/', $combo);
                $variant = Variant::firstOrCreate(['name' => $name]);
                $extra = (float) ($row['variants']['extra'][$combo[0]] ?? 0);
                $pv = ProductVariant::create([
                    'product_id' => $product->id, 'variant_id' => $variant->id, 'position' => $position + 1,
                    'item_code' => $row['code'].'-'.strtoupper(Str::slug($name, '')),
                    'additional_cost' => round($extra * 0.7, 2), 'additional_price' => $extra, 'qty' => 0,
                ]);
                $variants[] = $pv;
            }
        }

        $this->catalogue[$row['code']] = [
            'product' => $product, 'row' => $row, 'unit' => $unit, 'purchase_unit' => $purchaseUnit,
            'tax_rate' => $tax ? (float) $tax->rate : 0.0, 'variants' => $variants,
        ];
        $this->count('products');
    }

    /** Whether this vertical runs the eCommerce storefront. */
    protected function storefront(): bool
    {
        return !empty($this->def['features']['ecommerce']);
    }

    /** Hook for vertical-specific masters (tables, kitchens, ...). */
    protected function verticalSetup(): void
    {
        if (method_exists($this, $method = 'setup'.ucfirst($this->def['key']))) {
            $this->{$method}();
        }
    }

    // ------------------------------------------------------------------
    // Stock in
    // ------------------------------------------------------------------

    protected function stockable(array $entry): bool
    {
        return in_array($entry['row']['type'] ?? 'standard', ['standard'], true);
    }

    protected function supplierFor(array $entry): array
    {
        foreach ($this->suppliers as $supplier) {
            if (in_array($entry['row']['brand'] ?? null, $supplier['brands'], true)
                || in_array($entry['row']['category'], $supplier['categories'], true)) {
                return $supplier;
            }
        }

        return $this->suppliers[crc32($entry['row']['category']) % count($this->suppliers)];
    }

    protected function openingPurchases(): void
    {
        $branchShare = (float) ($this->def['history']['second_branch_share'] ?? 0);
        $batchPlan = $this->def['features']['batches'] ?? null;
        $nearExpiry = $batchPlan['near_expiry'] ?? 0;
        $expired = $batchPlan['expired'] ?? 0;

        foreach ($this->warehouses as $whIndex => $warehouseId) {
            if ($whIndex > 1) {
                break;
            }
            $share = $whIndex === 0 ? (count($this->warehouses) > 1 ? 1 - $branchShare : 1) : $branchShare;
            if ($share <= 0) {
                continue;
            }
            $bySupplier = [];
            foreach ($this->catalogue as $code => $entry) {
                if (!$this->stockable($entry) || !empty($entry['row']['flags']['no_branch']) && $whIndex > 0) {
                    continue;
                }
                $target = (float) ($entry['row']['stock'] ?? 0);
                if (!empty($entry['row']['flags']['low_stock'])) {
                    // Low-stock items start at their alert level and are never restocked.
                    $target = max(2, (float) ($entry['row']['alert'] ?? 2));
                }
                $qty = $this->roundQty($entry, $target * $share);
                if ($qty <= 0) {
                    continue;
                }
                $lines = [];
                if (!empty($entry['row']['flags']['batch'])) {
                    $first = $this->roundQty($entry, $qty * 0.6);
                    $lines[] = ['qty' => $first, 'batch' => $this->batchNo($code, 'A', $whIndex), 'expiry' => $this->today->copy()->addMonths($this->rng->between(7, 20))];
                    $lines[] = ['qty' => $qty - $first, 'batch' => $this->batchNo($code, 'B', $whIndex), 'expiry' => $this->today->copy()->addMonths($this->rng->between(14, 30))];
                    if ($whIndex === 0 && $nearExpiry > 0 && ($entry['row']['weight'] ?? 1) <= 2) {
                        $nearExpiry--;
                        $lines[] = ['qty' => $this->roundQty($entry, max(4, $qty * 0.1)), 'batch' => $held = $this->batchNo($code, 'N', $whIndex), 'expiry' => $this->today->copy()->addDays($this->rng->between(18, 55))];
                        $this->heldBatches[] = $held;
                        $this->notes[] = "Near-expiry batch for {$entry['row']['name']}";
                    } elseif ($whIndex === 0 && $expired > 0 && ($entry['row']['weight'] ?? 1) <= 2) {
                        $expired--;
                        $lines[] = ['qty' => $this->roundQty($entry, max(3, $qty * 0.05)), 'batch' => $held = $this->batchNo($code, 'X', $whIndex), 'expiry' => $this->today->copy()->subDays($this->rng->between(4, 12))];
                        $this->heldBatches[] = $held;
                        $this->notes[] = "Expired batch kept in stock for {$entry['row']['name']}";
                    }
                } elseif (!empty($entry['variants'])) {
                    $per = max(1, $this->roundQty($entry, $qty / count($entry['variants'])));
                    foreach ($entry['variants'] as $pv) {
                        $lines[] = ['qty' => $per, 'variant' => $pv];
                    }
                } else {
                    $lines[] = ['qty' => $qty];
                }
                foreach ($lines as $line) {
                    $bySupplier[$this->supplierFor($entry)['id']][] = ['code' => $code] + $line;
                }
            }
            foreach ($bySupplier as $supplierId => $lines) {
                $supplier = collect($this->suppliers)->firstWhere('id', $supplierId);
                // The first supplier on credit gives the demo a purchase due.
                $paidShare = !empty($supplier['credit']) ? 0.5 : 1.0;
                $this->createPurchase($warehouseId, $supplierId, $lines, $paidShare, 'Opening stock');
            }
        }
    }

    protected function batchNo(string $code, string $suffix, int $wh): string
    {
        return strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $code), 0, 2)).$this->rng->between(1000, 9999).$suffix.$wh;
    }

    protected function roundQty(array $entry, float $qty): float
    {
        $flags = $entry['row']['flags'] ?? [];

        return !empty($flags['embedded']) || !empty($flags['decimal']) ? round($qty, 1) : (float) max(0, (int) floor($qty));
    }

    /**
     * @param array $lines [code, qty (base units), batch?, expiry?, variant?]
     */
    protected function createPurchase(int $warehouseId, int $supplierId, array $lines, float $paidShare, string $note, ?Carbon $at = null): ?Purchase
    {
        $data = [
            'product_id' => [], 'product_code' => [], 'qty' => [], 'recieved' => [], 'purchase_unit' => [],
            'unit_cost' => [], 'net_unit_cost' => [], 'net_unit_margin' => [], 'net_unit_margin_type' => [],
            'net_unit_price' => [], 'discount' => [], 'tax_rate' => [], 'tax' => [], 'subtotal' => [],
            'batch_no' => [], 'expired_date' => [], 'imei_number' => [],
        ];
        $total = 0.0;
        $totalQty = 0.0;
        foreach ($lines as $line) {
            $entry = $this->catalogue[$line['code']];
            $product = $entry['product'];
            $factor = $entry['purchase_unit']->id !== $entry['unit']->id ? (float) $entry['purchase_unit']->operation_value : 1.0;
            $qty = $factor > 1 ? max(1, (int) ceil($line['qty'] / $factor)) : $line['qty'];
            $unitCost = round((float) $entry['row']['cost'] * $factor + (float) ($line['variant']->additional_cost ?? 0), 2);
            $subtotal = round($unitCost * $qty, 2);
            $data['product_id'][] = $product->id;
            $data['product_code'][] = isset($line['variant']) ? $line['variant']->item_code : $product->code;
            $data['qty'][] = $qty;
            $data['recieved'][] = $qty;
            $data['purchase_unit'][] = $entry['purchase_unit']->unit_name;
            $data['unit_cost'][] = $unitCost;
            $data['net_unit_cost'][] = $unitCost;
            $data['net_unit_margin'][] = 0;
            $data['net_unit_margin_type'][] = 'flat';
            $data['net_unit_price'][] = $entry['row']['price'];
            $data['discount'][] = 0;
            $data['tax_rate'][] = 0;
            $data['tax'][] = 0;
            $data['subtotal'][] = $subtotal;
            $data['batch_no'][] = $line['batch'] ?? null;
            $data['expired_date'][] = isset($line['expiry']) ? $line['expiry']->toDateString() : null;
            $data['imei_number'][] = !empty($entry['row']['flags']['imei']) ? $this->newImeis($product->id, (int) $qty) : null;
            $total += $subtotal;
            $totalQty += $qty;
        }
        if (!$data['product_id']) {
            return null;
        }
        $total = round($total, 2);
        $paid = round($total * $paidShare, 2);
        $data += [
            'reference_no' => 'PO-'.now()->format('ymd').'-'.str_pad((string) $this->count('purchases'), 4, '0', STR_PAD_LEFT),
            'currency_id' => 1, 'exchange_rate' => 1, 'warehouse_id' => $warehouseId, 'supplier_id' => $supplierId,
            'status' => 1, 'payment_status' => $paid >= $total ? 4 : ($paid > 0 ? 2 : 1),
            'item' => count($data['product_id']), 'total_qty' => $totalQty, 'total_discount' => 0, 'total_tax' => 0,
            'total_cost' => $total, 'order_tax_rate' => 0, 'order_tax' => 0, 'order_discount' => 0, 'shipping_cost' => 0,
            'grand_total' => $total, 'paid_amount' => $paid, 'note' => $note,
            'created_at' => ($at ?? now())->format('Y-m-d H:i:s'),
        ];
        if ($paid > 0) {
            $data += [
                'paying_amount' => [$paid], 'amount' => [$paid], 'paid_by_id' => [1],
                'account_id' => $this->bankAccountId, 'payment_note' => $note.' payment',
            ];
        }

        $purchase = app(PurchaseDomainService::class)->createPurchase($data, $this->admin);
        $this->purchasesMade[] = ['id' => $purchase->id, 'warehouse_id' => $warehouseId, 'supplier_id' => $supplierId, 'total' => $total, 'paid' => $paid];

        return $purchase;
    }

    protected function newImeis(int $productId, int $qty): string
    {
        $list = [];
        for ($i = 0; $i < $qty; $i++) {
            $body = '35'.str_pad((string) ($productId % 1000), 3, '0', STR_PAD_LEFT).str_pad((string) $this->rng->between(0, 9999999), 7, '0', STR_PAD_LEFT)
                .str_pad((string) ($this->count('imei') % 1000), 3, '0', STR_PAD_LEFT);
            $list[] = substr($body, 0, 15);
        }

        return implode(',', $list);
    }

    protected function openingDeposits(): void
    {
        foreach ($this->customers as $customer) {
            if ($customer['deposit'] > 0) {
                $this->addDeposit($customer['id'], $customer['deposit'], 'Advance deposit on account');
            }
        }
    }

    protected function addDeposit(int $customerId, float $amount, string $note): void
    {
        DB::transaction(function () use ($customerId, $amount, $note) {
            app(PaymentAccountService::class)->assertValidDepositReceivingAccountId($this->bankAccountId);
            app(CustomerDepositService::class)->addGross($customerId, $amount);
            $deposit = Deposit::create([
                'user_id' => $this->admin->id, 'customer_id' => $customerId, 'amount' => $amount,
                'warehouse_id' => $this->warehouses[0], 'request_token' => (string) Str::uuid(),
                'deposit_type' => 'live', 'account_id' => $this->bankAccountId, 'note' => $note,
            ]);
            $result = app(AccountingService::class)->recordDeposit($deposit, 'deposit_created');
            if (!$result->success) {
                throw new RuntimeException('Deposit accounting failed: '.$result->error);
            }
        });
        $this->count('deposits');
    }

    // ------------------------------------------------------------------
    // History
    // ------------------------------------------------------------------

    protected function runHistory(): void
    {
        $h = $this->def['history'];
        $days = (int) $h['days'];
        $scenarioDays = $this->scenarioDays($days);
        for ($d = 0; $d < $days; $d++) {
            $date = $this->start->copy()->addDays($d);
            $this->travel($date->copy()->setTime(7, 30));
            // One commit per day: each service's own transaction becomes a
            // savepoint, which avoids a disk flush per sale.
            DB::beginTransaction();
            try {
                $this->historyDay($d, $date, $days, $scenarioDays, $h);
                DB::commit();
            } catch (Throwable $e) {
                DB::rollBack();
                throw $e;
            }
        }
    }

    protected function historyDay(int $d, Carbon $date, int $days, array $scenarioDays, array $h): void
    {
        $this->dailyExpenses($d, $date);
        if ($d > 0 && $d % (int) ($h['restock_every_days'] ?? 14) === 0) {
            $this->restock($date->copy()->setTime(8, 15));
        }
        if (count($this->warehouses) > 1 && $d > 0 && $d % (int) ($h['transfer_every_days'] ?? 15) === 0) {
            $this->transfer($date->copy()->setTime(8, 45));
        }
        $this->salesForDay($d, $date);
        if ($d > 0 && $d % 7 === 0) {
            $this->collectDues($date->copy()->setTime(18, 30));
        }
        foreach ($scenarioDays[$d] ?? [] as $scenario) {
            $this->runScenario($scenario, $date->copy()->setTime(17, $this->rng->between(0, 50)));
        }
        $this->dailyVerticalHook($d, $date);
        if ($d % 15 === 0) {
            $this->log("  day {$d}/{$days}: ".($this->counters['sales'] ?? 0).' sales');
        }
    }

    protected function scenarioDays(int $days): array
    {
        $h = $this->def['history'];
        $map = [];
        $spread = function (string $name, int $count, float $from, float $to) use (&$map, $days) {
            for ($i = 0; $i < $count; $i++) {
                $day = (int) floor($days * ($from + ($to - $from) * ($count === 1 ? 0.5 : $i / ($count - 1))));
                $map[max(1, min($days - 1, $day))][] = $name;
            }
        };
        $spread('return', (int) ($h['returns'] ?? 2), 0.2, 0.85);
        $spread('exchange', (int) ($h['exchanges'] ?? 1), 0.3, 0.9);
        $spread('purchase_return', (int) ($h['purchase_returns'] ?? 1), 0.78, 0.92);
        $spread('adjustment', (int) ($h['adjustments'] ?? 1), 0.5, 0.7);
        foreach ($this->def['history']['scenarios'] ?? [] as $name => $count) {
            $spread($name, (int) $count, 0.15, 0.95);
        }

        return $map;
    }

    protected function dailyVerticalHook(int $day, Carbon $date): void
    {
        $this->dailyFeatures($day, $date);
        if (method_exists($this, $method = 'daily'.ucfirst($this->def['key']))) {
            $this->{$method}($day, $date);
        }
    }

    protected function salesForDay(int $d, Carbon $date): void
    {
        $h = $this->def['history'];
        [$min, $max] = $h['sales_per_day'];
        $growth = 0.88 + 0.24 * ($d / max(1, (int) $h['days']));      // a gentle upward trend
        $weekday = in_array($date->dayOfWeekIso, [5, 6], true) ? 1.2 : ($date->dayOfWeekIso === 7 ? 0.8 : 1.0);
        $count = max(1, (int) round($this->rng->between($min, $max) * $growth * $weekday));
        $times = [];
        for ($i = 0; $i < $count; $i++) {
            $times[] = $this->rng->between(9 * 60, 20 * 60 + 45);
        }
        sort($times);
        foreach ($times as $minute) {
            $at = $date->copy()->setTime(intdiv($minute, 60), $minute % 60, $this->rng->between(0, 59));
            $this->randomSale($at);
        }
    }

    protected function randomSale(Carbon $at, array $overrides = []): ?Sale
    {
        $h = $this->def['history'];
        $warehouseIndex = count($this->warehouses) > 1 && $this->rng->chance((float) ($h['second_branch_share'] ?? 0)) ? 1 : 0;
        $warehouseId = $overrides['warehouse_id'] ?? $this->warehouses[$warehouseIndex];
        $customer = $this->rng->chance((float) ($h['named_customer_share'] ?? 0.2)) && count($this->customers) > 1
            ? $this->rng->pick(array_slice($this->customers, 1))
            : $this->customers[0];
        $customer = $overrides['customer'] ?? $customer;

        [$minLines, $maxLines] = $h['lines'];
        $wanted = $this->rng->between($minLines, $maxLines);
        $lines = [];
        $seen = [];
        $pool = $overrides['pool'] ?? $this->salePool();
        for ($attempt = 0; $attempt < $wanted * 4 && count($lines) < $wanted; $attempt++) {
            $code = $this->rng->weightedItem($pool, fn ($c) => $this->catalogue[$c]['row']['weight'] ?? 1);
            if (isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $line = $this->prepareLine($code, $warehouseId, $at);
            if ($line) {
                $lines[] = $line;
            }
        }
        if (!$lines) {
            return null;
        }

        $method = $overrides['payment'] ?? $this->rng->weightedKey($h['payment_mix'] ?? ['cash' => 0.7, 'card' => 0.3]);
        if ($method === 'credit' && !$customer['credit'] && !isset($overrides['customer'])) {
            // Credit sales go to account customers (walk-in cannot buy on credit).
            $accounts = array_values(array_filter($this->customers, fn ($c) => $c['credit']));
            $customer = $accounts ? $this->rng->pick($accounts) : $customer;
        }
        if ($method === 'credit' && !$customer['credit']) {
            $method = 'cash';
        }
        if ($method === 'cash' && $customer['deposit'] > 0 && $this->rng->chance(0.3)) {
            $method = 'deposit';
        }
        $note = null;
        if (!empty($h['sale_notes']) && $this->rng->chance(0.12)) {
            $note = $this->rng->pick($h['sale_notes']);
        }

        return $this->createSale($warehouseId, $customer, $lines, $method, $at, $note,
            array_merge($this->saleExtras($customer, $at), $overrides['extra'] ?? []));
    }

    /** Product codes eligible for ordinary sales. */
    protected function salePool(): array
    {
        static $cache = [];
        $key = spl_object_id($this);
        if (!isset($cache[$key])) {
            $cache[$key] = array_values(array_filter(array_keys($this->catalogue), function ($code) {
                $row = $this->catalogue[$code]['row'];

                return empty($row['flags']['not_for_sale']) && ($row['type'] ?? 'standard') !== 'ingredient';
            }));
        }

        return $cache[$key];
    }

    /**
     * Pick quantity, unit, batch, variant or IMEIs for one line, or null when
     * the warehouse cannot supply it.
     */
    protected function prepareLine(string $code, int $warehouseId, Carbon $at, ?float $qty = null): ?array
    {
        $entry = $this->catalogue[$code];
        $row = $entry['row'];
        $product = $entry['product'];
        $flags = $row['flags'] ?? [];
        [$minQty, $maxQty] = $row['qty'] ?? $this->def['history']['qty'];
        if ($qty === null) {
            $qty = !empty($flags['embedded'])
                ? round($this->rng->between(25, 250) / 100, 2)
                : (float) $this->rng->between($minQty, $maxQty);
        }
        if (!empty($flags['imei'])) {
            $qty = 1.0;
        }
        $price = !empty($flags['promo']) ? (float) $flags['promo'] : (float) $row['price'];
        $line = ['code' => $code, 'qty' => $qty, 'unit' => $entry['unit']->unit_name, 'price' => $price,
            'variant' => null, 'batch_id' => null, 'imei' => null];
        $type = $row['type'] ?? 'standard';

        if (in_array($type, ['service', 'digital'], true)) {
            $line['unit'] = 'n/a';

            return $line;
        }
        if ($type === 'combo') {
            foreach ($row['components'] as [$componentCode, $componentQty]) {
                $component = $this->catalogue[$componentCode]['product'];
                if ($this->available($component->id, $warehouseId) < $componentQty * $qty) {
                    return null;
                }
            }
            $line['unit'] = 'n/a';

            return $line;
        }
        if (!empty($entry['variants'])) {
            $candidates = array_values(array_filter($entry['variants'], fn ($pv) => $this->available($product->id, $warehouseId, $pv->variant_id) >= $qty));
            if (!$candidates) {
                return null;
            }
            $pv = $this->rng->pick($candidates);
            $line['variant'] = $pv;
            $line['price'] = $price + (float) $pv->additional_price;

            return $line;
        }
        if (!empty($flags['batch'])) {
            $batch = DB::table('product_warehouse')
                ->join('product_batches', 'product_batches.id', '=', 'product_warehouse.product_batch_id')
                ->where('product_warehouse.product_id', $product->id)
                ->where('product_warehouse.warehouse_id', $warehouseId)
                ->where('product_warehouse.qty', '>=', $qty)
                ->where('product_batches.expired_date', '>', $at->toDateString())
                ->when($this->heldBatches, fn ($q) => $q->whereNotIn('product_batches.batch_no', $this->heldBatches))
                ->orderBy('product_batches.expired_date')
                ->value('product_batches.id');
            if (!$batch) {
                return null;
            }
            $line['batch_id'] = (int) $batch;

            return $line;
        }
        if (!empty($flags['imei'])) {
            $csv = Product_Warehouse::where('product_id', $product->id)->where('warehouse_id', $warehouseId)
                ->whereNull('variant_id')->value('imei_number');
            $imeis = array_values(array_filter(explode(',', (string) $csv)));
            if (!$imeis) {
                return null;
            }
            $line['imei'] = $imeis[0];

            return $line;
        }
        if ($this->available($product->id, $warehouseId) < $qty) {
            return null;
        }

        return $line;
    }

    protected function available(int $productId, int $warehouseId, ?int $variantId = null): float
    {
        $query = Product_Warehouse::where('product_id', $productId)->where('warehouse_id', $warehouseId);
        $variantId ? $query->where('variant_id', $variantId) : $query->whereNull('variant_id');

        return (float) $query->sum('qty');
    }

    /**
     * @param string $method cash|card|credit|partial|deposit
     */
    protected function createSale(int $warehouseId, array $customer, array $lines, string $method, Carbon $at, ?string $note = null, array $extra = []): ?Sale
    {
        $data = [
            'product_id' => [], 'product_code' => [], 'qty' => [], 'sale_unit' => [], 'net_unit_price' => [],
            'discount' => [], 'tax_rate' => [], 'tax' => [], 'subtotal' => [],
            'product_batch_id' => [], 'imei_number' => [], 'product_variant_id' => [], 'variant_id' => [],
        ];
        $grand = 0.0;
        $totalQty = 0.0;
        $totalTax = 0.0;
        foreach ($lines as $line) {
            $entry = $this->catalogue[$line['code']];
            $net = round($line['price'] * $line['qty'], 2);
            $tax = round($net * $entry['tax_rate'] / 100, 2);
            $data['product_id'][] = $entry['product']->id;
            $data['product_code'][] = $line['variant'] ? $line['variant']->item_code : $entry['product']->code;
            $data['qty'][] = $line['qty'];
            $data['sale_unit'][] = $line['unit'];
            $data['net_unit_price'][] = $line['price'];
            $data['discount'][] = 0;
            $data['tax_rate'][] = $entry['tax_rate'];
            $data['tax'][] = $tax;
            $data['subtotal'][] = round($net + $tax, 2);
            $data['product_batch_id'][] = $line['batch_id'];
            $data['imei_number'][] = $line['imei'];
            $data['product_variant_id'][] = $line['variant']?->id;
            $data['variant_id'][] = $line['variant']?->variant_id;
            $grand += $net + $tax;
            $totalTax += $tax;
            $totalQty += $line['qty'];
        }
        $grand = round($grand, 2);
        $paying = match ($method) {
            'credit', 'credit_open' => 0.0,
            'installment' => (float) ($extra['_paying'] ?? 0),
            'partial' => round($grand * 0.4, 2),
            'deposit' => min($grand, max(0, $this->depositBalance($customer['id']))),
            default => $grand,
        };
        if ($method === 'deposit' && $paying <= 0) {
            $method = 'cash';
            $paying = $grand;
        }
        $paidBy = match ($method) {
            'card' => 3,
            'deposit' => 6,
            default => 1,
        };

        $data += [
            'reference_no' => $extra['reference_no'] ?? ('posr-'.$at->format('ymd').'-'.str_pad((string) (($this->counters['sales'] ?? 0) + 1), 5, '0', STR_PAD_LEFT)),
            'customer_id' => $customer['id'], 'warehouse_id' => $warehouseId, 'biller_id' => 1,
            'currency_id' => 1, 'exchange_rate' => 1,
            'item' => count($lines), 'total_qty' => $totalQty, 'total_discount' => 0, 'total_tax' => round($totalTax, 2),
            'total_price' => $grand, 'order_tax_rate' => 0, 'order_tax' => 0, 'order_discount' => 0,
            'shipping_cost' => 0, 'grand_total' => $grand,
            'paid_amount' => [$paying], 'paying_amount' => [$paying], 'paid_by_id' => [$paidBy],
            'account_id' => $method === 'card' ? $this->bankAccountId : $this->cashAccountId,
            'sale_status' => 1, 'pos' => 1, 'sale_note' => $note,
            'created_at' => $at->format('Y-m-d H:i:s'),
        ];
        unset($extra['_paying']);
        $data = $this->decimalStrings(array_merge($data, $extra));

        $this->travel($at);
        $profile = (bool) env('VERTICAL_DEMO_PROFILE', false);
        if ($profile) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $t0 = microtime(true);
        }
        try {
            $sale = app(SaleDomainService::class)->createSale($data, $this->admin);
            if ($profile) {
                $this->counters['profile_sale_ms'] = ($this->counters['profile_sale_ms'] ?? 0) + (int) round((microtime(true) - $t0) * 1000);
                $this->counters['profile_sale_queries'] = ($this->counters['profile_sale_queries'] ?? 0) + count(DB::getQueryLog());
                if (!isset($this->counters['profile_top'])) {
                    $byTable = [];
                    foreach (DB::getQueryLog() as $q) {
                        $key = preg_match('/(from|into|update)\s+`?(\w+)`?/i', $q['query'], $m) ? strtolower($m[1]).' '.$m[2] : 'other';
                        $byTable[$key] = ($byTable[$key] ?? 0) + 1;
                    }
                    arsort($byTable);
                    $this->notes[] = 'Profile first sale: '.json_encode(array_slice($byTable, 0, 15));
                    $this->counters['profile_top'] = 1;
                }
                DB::disableQueryLog();
            }
        } catch (Throwable $e) {
            $this->count('sales_skipped');
            if (count($this->notes) < 40) {
                $this->notes[] = 'Skipped sale at '.$at->toDateTimeString().': '.Str::limit($e->getMessage(), 160);
            }

            return null;
        }
        $this->count('sales');
        $sale = $sale->fresh();
        if ((float) $sale->grand_total - (float) $sale->paid_amount > 0.009) {
            $this->creditSales[] = $sale->id;
        } else {
            $this->paidSales[] = $sale->id;
        }

        return $sale;
    }

    /**
     * The sale service rejects PHP floats for money and quantities; send
     * canonical decimal strings like the POS form does.
     */
    protected function decimalStrings(array $data): array
    {
        $convert = function ($value) {
            if (is_float($value)) {
                $text = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');

                return $text === '' || $text === '-0' ? '0' : $text;
            }

            return $value;
        };
        foreach ($data as $key => $value) {
            $data[$key] = is_array($value) ? array_map($convert, $value) : $convert($value);
        }

        return $data;
    }

    protected function depositBalance(int $customerId): float
    {
        $customer = Customer::find($customerId);

        return $customer ? (float) $customer->deposit - (float) $customer->expense : 0.0;
    }

    protected function restock(Carbon $at): void
    {
        foreach (array_slice($this->warehouses, 0, 2) as $whIndex => $warehouseId) {
            $share = $whIndex === 0 ? (count($this->warehouses) > 1 ? 1 - (float) ($this->def['history']['second_branch_share'] ?? 0) : 1)
                : (float) ($this->def['history']['second_branch_share'] ?? 0);
            if ($share <= 0) {
                continue;
            }
            $bySupplier = [];
            foreach ($this->catalogue as $code => $entry) {
                if (!$this->stockable($entry) || !empty($entry['row']['flags']['low_stock'])) {
                    continue;
                }
                $target = (float) ($entry['row']['stock'] ?? 0) * $share;
                if ($target <= 0) {
                    continue;
                }
                $product = $entry['product'];
                if (!empty($entry['variants'])) {
                    $per = max(1, $this->roundQty($entry, $target / count($entry['variants'])));
                    foreach ($entry['variants'] as $pv) {
                        $have = $this->available($product->id, $warehouseId, $pv->variant_id);
                        if ($have < $per * 0.45) {
                            $bySupplier[$this->supplierFor($entry)['id']][] = ['code' => $code, 'qty' => $per - $have, 'variant' => $pv];
                        }
                    }
                    continue;
                }
                $have = $this->available($product->id, $warehouseId);
                if ($have >= $target * 0.45) {
                    continue;
                }
                $line = ['code' => $code, 'qty' => $this->roundQty($entry, $target - $have)];
                if ($line['qty'] <= 0) {
                    continue;
                }
                if (!empty($entry['row']['flags']['batch'])) {
                    $line['batch'] = $this->batchNo($code, 'R', $whIndex);
                    $line['expiry'] = $at->copy()->addMonths($this->rng->between(12, 30));
                }
                $bySupplier[$this->supplierFor($entry)['id']][] = $line;
            }
            foreach ($bySupplier as $supplierId => $lines) {
                $supplier = collect($this->suppliers)->firstWhere('id', $supplierId);
                // Credit restocks in the last weeks stay unpaid, so the dashboard's
                // 30-day purchase-due card always has a balance.
                $late = $at->greaterThanOrEqualTo($this->start->copy()->addDays((int) $this->def['history']['days'] - 25));
                $paidShare = !empty($supplier['credit']) && ($this->rng->chance(0.5) || $late) ? 0.0 : 1.0;
                $this->createPurchase($warehouseId, $supplierId, $lines, $paidShare, 'Restock', $at);
            }
        }
    }

    protected function transfer(Carbon $at): void
    {
        $candidates = array_values(array_filter($this->catalogue, fn ($e) => $this->stockable($e)
            && empty($e['row']['flags']['batch']) && empty($e['row']['flags']['imei']) && empty($e['variants'])
            && empty($e['row']['flags']['low_stock'])));
        if (!$candidates) {
            return;
        }
        $data = ['product_id' => [], 'product_code' => [], 'qty' => [], 'purchase_unit' => [], 'net_unit_cost' => [],
            'tax_rate' => [], 'tax' => [], 'subtotal' => []];
        $total = 0;
        $totalQty = 0;
        for ($i = 0; $i < 4; $i++) {
            $entry = $this->rng->pick($candidates);
            $product = $entry['product'];
            if (in_array($product->id, $data['product_id'], true)) {
                continue;
            }
            $have = $this->available($product->id, $this->warehouses[0]);
            $qty = $this->roundQty($entry, min($have * 0.2, max(2, ($entry['row']['stock'] ?? 10) * 0.1)));
            if ($qty <= 0) {
                continue;
            }
            $cost = (float) $entry['row']['cost'];
            $data['product_id'][] = $product->id;
            $data['product_code'][] = $product->code;
            $data['qty'][] = $qty;
            $data['purchase_unit'][] = $entry['unit']->unit_name;
            $data['net_unit_cost'][] = $cost;
            $data['tax_rate'][] = 0;
            $data['tax'][] = 0;
            $data['subtotal'][] = round($cost * $qty, 2);
            $total += $cost * $qty;
            $totalQty += $qty;
        }
        if (!$data['product_id']) {
            return;
        }
        $this->travel($at);
        try {
            app(TransferDomainService::class)->createTransfer($data + [
                'reference_no' => 'TR-'.$at->format('ymd').'-'.str_pad((string) (($this->counters['transfers'] ?? 0) + 1), 3, '0', STR_PAD_LEFT),
                'from_warehouse_id' => $this->warehouses[0], 'to_warehouse_id' => $this->warehouses[1],
                'status' => 1, 'total_qty' => $totalQty, 'total_discount' => 0, 'total_tax' => 0,
                'total_cost' => round($total, 2), 'shipping_cost' => 0, 'grand_total' => round($total, 2),
                'note' => 'Branch top-up', 'created_at' => $at->format('Y-m-d H:i:s'),
            ], $this->admin);
            $this->count('transfers');
        } catch (Throwable $e) {
            $this->notes[] = 'Transfer skipped: '.Str::limit($e->getMessage(), 160);
        }
    }

    protected function dailyExpenses(int $d, Carbon $date): void
    {
        foreach ($this->def['expenses'] ?? [] as $i => $spec) {
            $every = (int) $spec['every_days'];
            if ($d % $every !== ($i % $every)) {
                continue;
            }
            $amount = round((float) $spec['amount'] * (0.9 + 0.2 * $this->rng->float()), 2);
            $this->createExpense($spec['category'], $amount, $date->copy()->setTime(11, 0));
        }
    }

    protected function createExpense(string $categoryName, float $amount, Carbon $at): void
    {
        $category = ExpenseCategory::firstOrCreate(['name' => $categoryName], [
            'code' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $categoryName), 0, 3)).$this->rng->between(100, 999),
            'is_active' => true,
        ]);
        $this->travel($at);
        DB::transaction(function () use ($category, $amount, $at, $categoryName) {
            $expense = Expense::create([
                'reference_no' => 'EX-'.$at->format('ymd').'-'.str_pad((string) $this->count('expenses'), 3, '0', STR_PAD_LEFT),
                'expense_category_id' => $category->id, 'warehouse_id' => $this->warehouses[0],
                'account_id' => $this->bankAccountId, 'user_id' => $this->admin->id, 'amount' => $amount,
                'tax_id' => null, 'tax_rate' => 0, 'tax' => 0, 'note' => $categoryName,
                'created_at' => $at->format('Y-m-d H:i:s'),
            ]);
            $result = app(AccountingService::class)->recordExpense($expense);
            if (!$result->isSuccess()) {
                throw new RuntimeException('Expense accounting failed: '.$result->getMessage());
            }
            if ($result->isPosted()) {
                $expense->update(['accounting_status' => 'posted']);
            }
        });
    }

    protected function collectDues(Carbon $at): void
    {
        $open = Sale::whereIn('id', $this->creditSales)->whereRaw('grand_total - paid_amount > 0.009')
            ->where('sale_status', 1)->orderBy('id')->get();
        foreach ($open as $i => $sale) {
            // Leave the newest dues open so the demo shows receivables.
            if ($sale->created_at->gt($at->copy()->subDays(10)) || $this->rng->chance(0.35)) {
                continue;
            }
            $due = round((float) $sale->grand_total - (float) $sale->paid_amount, 2);
            $amount = $this->rng->chance(0.6) ? $due : round($due * 0.5, 2);
            $this->travel($at->copy()->addMinutes($i));
            try {
                app(SaleDomainService::class)->addSalePayment([
                    'sale_id' => $sale->id, 'amount' => $amount, 'paying_amount' => $amount,
                    'paid_by_id' => $this->rng->chance(0.5) ? 1 : 3,
                    'account_id' => $this->rng->chance(0.5) ? $this->cashAccountId : $this->bankAccountId,
                    'payment_note' => 'Payment received on account',
                ], $this->admin);
                $this->count('due_payments');
            } catch (Throwable $e) {
                $this->notes[] = 'Due payment skipped: '.Str::limit($e->getMessage(), 160);
            }
        }
    }

    // ------------------------------------------------------------------
    // Scenarios: returns, exchanges, purchase returns, adjustments
    // ------------------------------------------------------------------

    protected function runScenario(string $scenario, Carbon $at): void
    {
        $this->travel($at);
        try {
            match ($scenario) {
                'return' => $this->saleReturn($at),
                'exchange' => $this->saleExchange($at),
                'purchase_return' => $this->purchaseReturn($at),
                'adjustment' => $this->damageAdjustment($at),
                default => method_exists($this, $m = 'scenario'.Str::studly($scenario)) ? $this->{$m}($at) : null,
            };
        } catch (Throwable $e) {
            $this->notes[] = "Scenario {$scenario} skipped: ".Str::limit($e->getMessage(), 200);
        }
    }

    /** A recent fully paid sale with a simple returnable first line. */
    protected function returnableLine(int $offset = 0, ?array $saleIds = null): ?array
    {
        $ids = array_reverse($saleIds ?? array_slice($this->paidSales, -60));
        foreach (array_slice($ids, $offset) as $saleId) {
            $sale = Sale::find($saleId);
            if (!$sale || (int) $sale->sale_status !== 1) {
                continue;
            }
            $ps = null;
            $entry = null;
            foreach (Product_Sale::where('sale_id', $sale->id)->whereNull('product_batch_id')->where('return_qty', 0)
                ->whereNull('imei_number')->orderBy('id')->get() as $candidate) {
                $candidateEntry = collect($this->catalogue)->first(fn ($e) => $e['product']->id === (int) $candidate->product_id);
                if ($candidateEntry && ($candidateEntry['row']['type'] ?? 'standard') === 'standard'
                    && empty($candidateEntry['row']['flags']['embedded']) && empty($candidateEntry['row']['flags']['decimal'])) {
                    $ps = $candidate;
                    $entry = $candidateEntry;
                    break;
                }
            }
            if (!$ps) {
                continue;
            }
            $code = $entry['product']->code;
            if ($ps->variant_id) {
                $code = ProductVariant::where('product_id', $ps->product_id)->where('variant_id', $ps->variant_id)->value('item_code') ?? $code;
            }

            return ['sale' => $sale, 'ps' => $ps, 'entry' => $entry, 'code' => $code,
                'unit' => Unit::find($ps->sale_unit_id)?->unit_name ?? $entry['unit']->unit_name];
        }

        return null;
    }

    protected function saleReturn(Carbon $at, ?array $item = null, ?string $note = null): void
    {
        $item ??= $this->returnableLine($this->counters['returns'] ?? 0);
        if (!$item) {
            return;
        }
        $ps = $item['ps'];
        $amount = round((float) $ps->total / max(1, (float) $ps->qty), 2);
        app(ReturnDomainService::class)->createReturn([
            'reference_no' => 'RET-'.$at->format('ymd').'-'.(($this->counters['returns'] ?? 0) + 1),
            'sale_id' => $item['sale']->id, 'refund' => 1, 'refund_amount' => $amount,
            'paying_method' => 'Cash', 'account_id' => $this->cashAccountId, 'change_sale_status' => 1,
            'product_id' => [$ps->product_id], 'product_code' => [$item['code']], 'qty' => [1],
            'sale_unit' => [$item['unit']], 'net_unit_price' => [(float) $ps->net_unit_price],
            'discount' => [0], 'tax_rate' => [(float) $ps->tax_rate], 'tax' => [round((float) $ps->tax / max(1, (float) $ps->qty), 2)],
            'subtotal' => [$amount], 'grand_total' => $amount, 'total_price' => $amount,
            'return_note' => $note ?? 'Customer returned one unit; item unopened.',
            'created_at' => $at->format('Y-m-d H:i:s'),
            // Restaurant returns are idempotent and need a request key, as the return form sends.
            'idempotency_key' => (string) Str::uuid(),
        ], $this->admin);
        $this->count('returns');
    }

    protected function saleExchange(Carbon $at): void
    {
        $item = $this->returnableLine(($this->counters['returns'] ?? 0) + 3 + ($this->counters['exchanges'] ?? 0));
        if (!$item) {
            return;
        }
        $ps = $item['ps'];
        $sale = $item['sale'];
        $price = (float) $ps->net_unit_price;
        // Replace with a different product of the same price, else the same item.
        $replacement = collect($this->catalogue)->first(function ($e) use ($price, $sale, $ps) {
            return ($e['row']['type'] ?? 'standard') === 'standard' && empty($e['variants']) && empty($e['row']['flags'])
                && $e['product']->id !== (int) $ps->product_id && abs((float) $e['row']['price'] - $price) < 0.005
                && $this->available($e['product']->id, $sale->warehouse_id) >= 1;
        }) ?? $item['entry'];
        $replacementCode = $replacement === $item['entry'] ? $item['code'] : $replacement['product']->code;
        $newPrice = $replacement === $item['entry'] ? $price : (float) $replacement['row']['price'];
        app(ExchangeDomainService::class)->createExchange([
            'reference_no' => 'EXC-'.$at->format('ymd').'-'.(($this->counters['exchanges'] ?? 0) + 1),
            'sale_id' => $sale->id, 'customer_id' => $sale->customer_id, 'warehouse_id' => $sale->warehouse_id,
            'biller_id' => $sale->biller_id, 'account_id' => $this->cashAccountId, 'paying_method' => 'Cash',
            'payment_type' => null, 'amount' => 0.00, 'type' => ['return', 'new'],
            'product_id' => [$ps->product_id, $replacement['product']->id],
            'product_code' => [$item['code'], $replacementCode], 'qty' => [1, 1],
            'sale_unit' => [$item['unit'], $replacement['unit']->unit_name],
            'net_unit_price' => [$price, $newPrice], 'discount' => [0, 0],
            'tax_rate' => [(float) $ps->tax_rate, $replacement['tax_rate']], 'tax' => [0, 0],
            'subtotal' => [$price, $newPrice], 'product_sale_id' => [$ps->id, null], 'is_exchange' => [$item['code']],
            'exchange_note' => 'Exchanged for a different item of the same price.',
            'created_at' => $at->format('Y-m-d H:i:s'),
        ], $this->admin);
        $this->count('exchanges');
    }

    protected function purchaseReturn(Carbon $at): void
    {
        foreach (array_reverse($this->purchasesMade) as $made) {
            $line = DB::table('product_purchases')->where('purchase_id', $made['id'])->whereNull('product_batch_id')
                ->whereNull('variant_id')->where(fn ($q) => $q->whereNull('imei_number')->orWhere('imei_number', ''))->first();
            if (!$line || $this->available((int) $line->product_id, (int) $made['warehouse_id']) < 2) {
                continue;
            }
            $product = Product::find($line->product_id);
            $cost = (float) $line->net_unit_cost;
            app(ReturnPurchaseDomainService::class)->createPurchaseReturn([
                'reference_no' => 'PRET-'.$at->format('ymd').'-'.(($this->counters['purchase_returns'] ?? 0) + 1),
                'purchase_id' => $made['id'], 'refund_amount' => 0.00, 'account_id' => null,
                'item' => 1, 'total_qty' => 1, 'total_discount' => 0, 'total_tax' => 0, 'total_price' => $cost,
                'order_tax_rate' => 0, 'order_tax' => 0, 'grand_total' => $cost, 'total_cost' => $cost,
                'is_return' => [$line->id], 'product_purchase_id' => [$line->id], 'product_id' => [$product->id],
                'product_code' => [$product->code], 'product_batch_id' => [null], 'imei_number' => [null], 'qty' => [1],
                'purchase_unit' => [Unit::findOrFail($line->purchase_unit_id)->unit_name],
                'net_unit_cost' => [$cost], 'discount' => [0], 'tax_rate' => [0], 'tax' => [0], 'subtotal' => [$cost],
                'return_note' => 'Damaged in delivery; returned to supplier for credit.',
                'created_at' => $at->format('Y-m-d H:i:s'),
            ], $this->admin);
            $this->count('purchase_returns');

            return;
        }
    }

    protected function damageAdjustment(Carbon $at): void
    {
        foreach ($this->catalogue as $entry) {
            if (!$this->stockable($entry) || !empty($entry['row']['flags']) || !empty($entry['variants'])) {
                continue;
            }
            if ($this->available($entry['product']->id, $this->warehouses[0]) < 6) {
                continue;
            }
            app(AdjustmentDomainService::class)->createAdjustment([
                'reference_no' => 'ADJ-'.$at->format('ymd').'-'.(($this->counters['adjustments'] ?? 0) + 1),
                'warehouse_id' => $this->warehouses[0], 'product_id' => [$entry['product']->id],
                'product_code' => [$entry['product']->code], 'qty' => [2], 'action' => ['-'],
                'unit_cost' => [(float) $entry['row']['cost']],
                'note' => 'Stock count: two units damaged on the shelf.',
                'created_at' => $at->format('Y-m-d H:i:s'),
            ], $this->admin);
            $this->count('adjustments');

            return;
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    protected function travel(Carbon $at): void
    {
        Carbon::setTestNow($at);
        \Illuminate\Support\Carbon::setTestNow($at);
    }

    protected function count(string $key): int
    {
        return $this->counters[$key] = ($this->counters[$key] ?? 0) + 1;
    }

    protected function log(string $message): void
    {
        if ($this->logger) {
            $this->clockStart ??= microtime(true);
            ($this->logger)(sprintf('[%6.1fs] %s', microtime(true) - $this->clockStart, $message));
        }
    }

    public function clearCaches(): void
    {
        foreach (['biller_list', 'brand_list', 'category_list', 'categories_list', 'coupon_list', 'customer_list',
            'customer_group_list', 'product_list', 'product_list_with_variant', 'warehouse_list', 'unit_list',
            'table_list', 'tax_list', 'currency', 'general_setting', 'pos_setting', 'user_role', 'permissions',
            'role_has_permissions', 'role_has_permissions_list', 'alert_product_count'] as $key) {
            cache()->forget($key);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

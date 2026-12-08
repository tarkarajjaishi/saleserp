<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

/** Permission-scoped, bounded quick navigation; not a transaction selection endpoint. */
class GlobalQuickSearchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'min:1', 'max:100']]);
        $q = trim($validated['q']);
        if ($q === '') return response()->json([]);
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
        $pattern = '%' . $escaped . '%';
        $short = mb_strlen($q) === 1;
        $user = $request->user();
        $role = Role::find($user->role_id);
        $can = static fn (string $permission): bool => $role && $role->hasPermissionTo($permission);
        $rows = [];
        $append = static function (string $group, $items, callable $url, callable $title) use (&$rows): void {
            foreach ($items as $item) $rows[] = [
                'type' => $group, 'title' => (string) $title($item),
                'url' => $url($item),
            ];
        };
        if ($can('products-index')) {
            $items = Product::query()->where('is_active', 1)->where(function ($query) use ($q, $pattern, $short) {
                $query->where('code', $q)->when(!$short, fn ($sub) => $sub->orWhereRaw("name LIKE ? ESCAPE '!'", [$pattern]))
                    ->orWhereRaw("code LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereExists(function ($sub) use ($pattern) {
                        $sub->selectRaw('1')->from('product_variants')
                            ->whereColumn('product_variants.product_id', 'products.id')
                            ->whereRaw("product_variants.item_code LIKE ? ESCAPE '!'", [$pattern]);
                    });
            })->orderBy('name')->limit(7)->get(['id','name','code']);
            $append('Product', $items, fn ($p) => $can('products-edit') ? route('products.edit', $p->id) : route('products.index'), fn ($p) => $p->code . ' — ' . $p->name);
        }
        if ($can('customers-index') && !$short) {
            $items = Customer::query()->where('is_active', 1)->where(function ($query) use ($pattern) {
                $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]);
            })->orderBy('name')->limit(6)->get(['id','name']);
            $append('Customer', $items, fn ($p) => route('customer.show', $p->id), fn ($p) => $p->name);
        }
        if ($can('suppliers-index') && !$short) {
            $items = Supplier::query()->where('is_active', 1)->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                ->orderBy('name')->limit(6)->get(['id','name']);
            $append('Supplier', $items, fn ($p) => route('supplier.show', $p->id), fn ($p) => $p->name);
        }
        if ($can('sales-index')) {
            $sales = Sale::query()->whereNull('sales.deleted_at');
            $this->transactionScope($sales, 'sales', $user);
            $items = $sales->whereRaw("sales.reference_no LIKE ? ESCAPE '!'", [$pattern])
                ->latest('sales.id')->limit(6)->get(['id','reference_no']);
            $append('Sale', $items, fn ($p) => $can('sales-edit') ? route('sales.edit', $p->id) : route('sale.invoice', $p->id), fn ($p) => $p->reference_no);
        }
        if ($can('purchases-index')) {
            $purchases = Purchase::query()->whereNull('purchases.deleted_at');
            $this->transactionScope($purchases, 'purchases', $user);
            $items = $purchases->whereRaw("purchases.reference_no LIKE ? ESCAPE '!'", [$pattern])
                ->latest('purchases.id')->limit(6)->get(['id','reference_no']);
            $append('Purchase', $items, fn ($p) => $can('purchases-edit') ? route('purchases.edit', $p->id) : route('purchases.index'), fn ($p) => $p->reference_no);
        }
        return response()->json($rows);
    }

    private function transactionScope($query, string $table, $user): void
    {
        if ($user->role_id <= 2) return;
        if (config('staff_access') === 'own') $query->where($table . '.user_id', $user->id);
        elseif (config('staff_access') === 'warehouse') $query->where($table . '.warehouse_id', $user->warehouse_id);
    }
}

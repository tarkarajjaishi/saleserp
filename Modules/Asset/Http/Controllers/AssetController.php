<?php

namespace Modules\Asset\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Services\WarehouseAccessService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Asset\Entities\Asset;
use Modules\Asset\Entities\AssetAllocation;
use Modules\Asset\Entities\AssetCategory;
use Modules\Asset\Entities\AssetEvent;
use Modules\Asset\Entities\AssetMaintenance;
use Modules\Asset\Entities\AssetRevocation;
use Modules\Asset\Entities\AssetWarranty;

class AssetController extends Controller
{
    public function dashboard(Request $request)
    {
        abort_unless($request->user()->can('asset-view'), 403);

        $total = (int) Asset::sum('quantity');
        $allocated = (int) AssetAllocation::sum('quantity') - (int) AssetRevocation::sum('quantity');
        $maintenance = (int) AssetMaintenance::whereIn('status', ['new', 'in_progress'])->sum('quantity');
        $mine = (int) AssetAllocation::where('user_id', $request->user()->id)->sum('quantity')
            - (int) AssetRevocation::whereHas('allocation', fn ($query) => $query->where('user_id', $request->user()->id))->sum('quantity');
        $expiring = AssetWarranty::with('asset.category')
            ->whereHas('asset')
            ->whereRaw('DATE_SUB(DATE_ADD(starts_on, INTERVAL months MONTH), INTERVAL 1 DAY) BETWEEN ? AND ?', [
                now()->toDateString(), now()->addDays(30)->toDateString(),
            ])->orderBy('starts_on')->limit(10)->get();
        $byCategory = Asset::query()->selectRaw('category_id, SUM(quantity) as total_quantity')
            ->groupBy('category_id')->with('category')->get();

        return view('asset::dashboard', compact('total', 'allocated', 'maintenance', 'mine', 'expiring', 'byCategory'));
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->can('asset-view'), 403);
        $filters = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:asset_categories,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'ownership_type' => ['nullable', Rule::in(['owned', 'rented', 'leased'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        if (!empty($filters['warehouse_id'])) {
            app(WarehouseAccessService::class)->authorizeWarehouse((int) $filters['warehouse_id']);
        }

        $assets = Asset::with(['category', 'warehouse'])
            ->withSum('allocations', 'quantity')
            ->withSum('revocations', 'quantity')
            ->withSum(['maintenances as unavailable_maintenance_sum' => fn ($query) =>
                $query->whereNull('allocation_id')->whereIn('status', ['new', 'in_progress'])], 'quantity')
            ->when($filters['category_id'] ?? null, fn ($query, $id) => $query->where('category_id', $id))
            ->when($filters['warehouse_id'] ?? null, fn ($query, $id) => $query->where('warehouse_id', $id))
            ->when($filters['ownership_type'] ?? null, fn ($query, $type) => $query->where('ownership_type', $type))
            ->when($filters['search'] ?? null, fn ($query, $term) => $query->where(fn ($search) =>
                $search->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")
                    ->orWhere('serial_no', 'like', "%{$term}%")))
            ->latest()->paginate(25)->withQueryString();
        $categories = AssetCategory::orderBy('name')->get();
        $warehouses = Warehouse::where('is_active', true)->orderBy('name')->get();

        return view('asset::assets.index', compact('assets', 'categories', 'warehouses', 'filters'));
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->can('asset-create'), 403);
        $asset = new Asset();
        $categories = AssetCategory::orderBy('name')->get();
        $warehouses = Warehouse::where('is_active', true)->orderBy('name')->get();

        return view('asset::assets.form', compact('asset', 'categories', 'warehouses'));
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->can('asset-create'), 403);
        $data = $this->validatedAsset($request, false);
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $data['warehouse_id']);
        if ($existing = Asset::where('request_key', $data['request_key'])->first()) {
            return redirect()->route('assets.show', $existing);
        }
        $image = $request->file('image')?->store('assets', 'local');

        try {
            $asset = DB::transaction(function () use ($data, $image, $request) {
                $warranties = $data['warranties'] ?? [];
                unset($data['warranties'], $data['image']);
                $code = $data['code'] ?? null;
                unset($data['code']);
                $asset = Asset::create($data + [
                    'code' => $code ?: 'TMP-' . Str::uuid(),
                    'image' => $image,
                    'created_by' => $request->user()->id,
                ]);
                if (!$code) {
                    $generated = sprintf('AST-%06d', $asset->id);
                    $suffix = 1;
                    while (Asset::where('code', $generated)->exists()) {
                        $generated = sprintf('AST-%06d-%d', $asset->id, $suffix++);
                    }
                    $asset->update(['code' => $generated]);
                }
                $asset->warranties()->createMany(array_map(fn ($warranty) =>
                    array_replace($warranty, ['additional_cost' => $warranty['additional_cost'] ?? 0]), $warranties));
                AssetEvent::create([
                    'asset_id' => $asset->id, 'warehouse_id' => $asset->warehouse_id,
                    'event_type' => 'created', 'quantity' => $asset->quantity,
                    'actor_id' => $request->user()->id,
                    'reference_type' => Asset::class, 'reference_id' => $asset->id,
                ]);

                return $asset;
            });
        } catch (\Throwable $exception) {
            if ($image) Storage::disk('local')->delete($image);
            if ($exception instanceof QueryException
                && ($existing = Asset::where('request_key', $data['request_key'])->first())) {
                return redirect()->route('assets.show', $existing);
            }
            throw $exception;
        }

        return redirect()->route('assets.show', $asset)->with('message', 'Asset created.');
    }

    public function show(Request $request, Asset $asset)
    {
        abort_unless($request->user()->can('asset-view'), 403);
        $asset->load(['category', 'warehouse', 'warranties', 'allocations.user',
            'allocations.revocations', 'maintenances.assignee', 'events.actor']);

        return view('asset::assets.show', compact('asset'));
    }

    public function image(Request $request, Asset $asset)
    {
        abort_unless($request->user()->canAny(['asset-view', 'asset-edit']), 403);
        abort_unless($asset->image && Storage::disk('local')->exists($asset->image), 404);

        return Storage::disk('local')->response($asset->image);
    }

    public function edit(Request $request, Asset $asset)
    {
        abort_unless($request->user()->can('asset-edit'), 403);
        $asset->load('warranties');
        $categories = AssetCategory::orderBy('name')->get();
        $warehouses = Warehouse::where('is_active', true)->orderBy('name')->get();

        return view('asset::assets.form', compact('asset', 'categories', 'warehouses'));
    }

    public function update(Request $request, Asset $asset)
    {
        abort_unless($request->user()->can('asset-edit'), 403);
        $data = $this->validatedAsset($request, true, $asset);
        $image = $request->file('image')?->store('assets', 'local');
        $oldImage = $asset->image;

        try {
            DB::transaction(function () use ($asset, $data, $image, $request) {
                $locked = Asset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
                if ((int) $data['quantity'] < (int) $locked->quantity - $locked->availableQuantity()) {
                    throw ValidationException::withMessages(['quantity' => 'Quantity cannot be below currently reserved units.']);
                }
                $warranties = $data['warranties'] ?? [];
                unset($data['warranties'], $data['image']);
                if ($image) $data['image'] = $image;
                $locked->update($data);
                $locked->warranties()->delete();
                $locked->warranties()->createMany(array_map(fn ($warranty) =>
                    array_replace($warranty, ['additional_cost' => $warranty['additional_cost'] ?? 0]), $warranties));
                AssetEvent::create([
                    'asset_id' => $locked->id, 'warehouse_id' => $locked->warehouse_id,
                    'event_type' => 'updated', 'quantity' => $locked->quantity,
                    'actor_id' => $request->user()->id,
                    'reference_type' => Asset::class, 'reference_id' => $locked->id,
                ]);
            });
        } catch (\Throwable $exception) {
            if ($image) Storage::disk('local')->delete($image);
            throw $exception;
        }
        if ($image && $oldImage) Storage::disk('local')->delete($oldImage);

        return redirect()->route('assets.show', $asset)->with('message', 'Asset updated.');
    }

    public function categories(Request $request)
    {
        abort_unless($request->user()->can('asset-category-manage'), 403);
        $categories = AssetCategory::withCount(['assets' => fn ($query) =>
            $query->withoutGlobalScope('authorized_warehouse')])->orderBy('name')->paginate(25);

        return view('asset::categories', compact('categories'));
    }

    public function storeCategory(Request $request)
    {
        abort_unless($request->user()->can('asset-category-manage'), 403);
        AssetCategory::create($request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:asset_categories,name'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]));

        return back()->with('message', 'Asset category created.');
    }

    public function updateCategory(Request $request, AssetCategory $category)
    {
        abort_unless($request->user()->can('asset-category-manage'), 403);
        $category->update($request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('asset_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:2000'],
        ]));

        return back()->with('message', 'Asset category updated.');
    }

    public function destroyCategory(Request $request, AssetCategory $category)
    {
        abort_unless($request->user()->can('asset-category-manage'), 403);
        if ($category->assets()->withoutGlobalScope('authorized_warehouse')->exists()) {
            throw ValidationException::withMessages(['category' => 'A category in use cannot be deleted.']);
        }
        $category->delete();

        return back()->with('message', 'Asset category deleted.');
    }

    private function validatedAsset(Request $request, bool $updating, ?Asset $asset = null): array
    {
        $rules = [
            'category_id' => ['nullable', 'integer', 'exists:asset_categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'model' => ['nullable', 'string', 'max:255'],
            'serial_no' => ['nullable', 'string', 'max:255', Rule::prohibitedIf((int) $request->input('quantity') > 1)],
            'purchase_date' => ['nullable', 'date_format:Y-m-d'],
            'ownership_type' => ['nullable', Rule::in(['owned', 'rented', 'leased'])],
            'unit_cost' => ['required', 'numeric', 'min:0', 'max:99999999999999'],
            'is_allocatable' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'max:5120'],
            'warranties' => ['nullable', 'array', 'max:50'],
            'warranties.*.starts_on' => ['required', 'date_format:Y-m-d'],
            'warranties.*.months' => ['required', 'integer', 'min:1', 'max:1200'],
            'warranties.*.additional_cost' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'warranties.*.notes' => ['nullable', 'string', 'max:2000'],
        ];
        if ($updating) {
            $rules['code'] = ['required', 'string', 'max:255', Rule::unique('assets', 'code')->ignore($asset->id)];
        } else {
            $rules['request_key'] = ['required', 'uuid'];
            $rules['warehouse_id'] = ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)];
            $rules['code'] = ['nullable', 'string', 'max:255', 'unique:assets,code'];
        }

        return $request->validate($rules);
    }
}

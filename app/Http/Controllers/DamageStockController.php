<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Warehouse;
use App\Models\Product_Warehouse;
use App\Models\Product;
use App\Models\DamageStock;
use App\Models\ProductDamageStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\Unit;
use App\Models\ProductVariant;
use Auth;
use Spatie\Permission\Models\Role;
use App\Services\AccountingService;

class DamageStockController extends Controller
{
    public function index()
    {
        $role = Role::find(Auth::user()->role_id);
        if ($role->hasPermissionTo('damage-stock')) {
            $lims_damage_all = DamageStock::orderBy('id', 'desc')->get();
            return view('backend.damage.index', compact('lims_damage_all'));
        } else {
            return redirect()->back()->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
        }
    }

    public function getProduct($warehouseId)
    {
        $purchaseSummary = DB::table('product_purchases')
            ->join('purchases', 'product_purchases.purchase_id', '=', 'purchases.id')
            ->where('purchases.warehouse_id', $warehouseId)
            ->whereNull('purchases.deleted_at')
            ->groupBy('product_purchases.product_id', 'product_purchases.variant_id')
            ->selectRaw('
                product_purchases.product_id,
                product_purchases.variant_id,
                SUM(product_purchases.qty) AS total_qty,
                SUM(product_purchases.total) AS total_cost
            ')
            ->get()
            ->keyBy(function ($row) {
                return $row->product_id . '_' . ($row->variant_id ?? 0);
            });

        $warehouseProducts = DB::table('products')
            ->join('product_warehouse', 'products.id', '=', 'product_warehouse.product_id')
            ->leftJoin('product_variants', function ($join) {
                $join->on('product_warehouse.product_id', '=', 'product_variants.product_id')
                    ->on('product_warehouse.variant_id', '=', 'product_variants.variant_id');
            })
            ->leftJoin('product_batches', 'product_warehouse.product_batch_id', '=', 'product_batches.id')
            ->where('products.is_active', 1)
            ->where('product_warehouse.warehouse_id', $warehouseId)
            ->where('product_warehouse.qty', '>', 0)
            ->select(
                'products.id',
                'products.name',
                'products.code',
                'products.cost',
                'products.is_imei',
                'products.is_batch',
                'product_warehouse.qty',
                'product_warehouse.variant_id',
                'product_warehouse.product_batch_id',
                'product_warehouse.imei_number',
                'product_variants.item_code',
                'product_batches.batch_no'
            )
            ->get();

        $product_code = [];
        $product_name = [];
        $product_qty  = [];
        $product_cost = [];
        $choices = [];

        foreach ($warehouseProducts as $p) {
            $variantId = $p->variant_id ? (int) $p->variant_id : null;
            $code = $p->item_code ?: $p->code;
            $key = $p->id . '_' . ($variantId ?? 0);
            $summary = $purchaseSummary[$key] ?? null;
            $cost = ($summary && $summary->total_qty > 0)
                ? round($summary->total_cost / $summary->total_qty, 4)
                : $p->cost;
            $identityChoices = [[
                'imei_number' => null,
                'quantity' => (float) $p->qty,
                'suffix' => $p->is_batch && $p->batch_no ? ' [Batch: '.$p->batch_no.']' : '',
            ]];
            if ($p->is_imei) {
                $imeis = array_values(array_filter(array_map('trim', explode(',', (string) $p->imei_number))));
                $batchSuffix = $p->is_batch && $p->batch_no ? ' [Batch: '.$p->batch_no.']' : '';
                $identityChoices = array_map(fn ($imei) => [
                    'imei_number' => $imei,
                    'quantity' => 1.0,
                    'suffix' => $batchSuffix.' [IMEI/Serial: '.$imei.']',
                ], $imeis);
            }

            foreach ($identityChoices as $identity) {
                $product_code[] = $code;
                $product_name[] = $p->name;
                $product_qty[] = $identity['quantity'];
                $product_cost[] = $cost;
                $choices[] = [
                    'label' => $code.' ('.$p->name.')'.$identity['suffix'],
                    'code' => $code,
                    'name' => $p->name,
                    'product_id' => (int) $p->id,
                    'variant_id' => $variantId,
                    'product_batch_id' => $p->product_batch_id ? (int) $p->product_batch_id : null,
                    'batch_no' => $p->batch_no,
                    'is_imei' => (bool) $p->is_imei,
                    'imei_number' => $identity['imei_number'],
                    'available_qty' => $identity['quantity'],
                    'unit_cost' => (float) $cost,
                ];
            }
        }

        return response()->json([
            0 => $product_code,
            1 => $product_name,
            2 => $product_qty,
            3 => $product_cost,
            'products' => $choices,
        ]);
    }

    public function limsProductSearch(Request $request)
    {
        $product_code    = explode("(", $request['data']);
        $product_info    = explode("|", $request['data']);
        $product_code[0] = rtrim($product_code[0], " ");

        $lims_product_data = Product::where([
            ['code', $product_code[0]],
            ['is_active', true]
        ])->first();

        if (!$lims_product_data) {
            $lims_product_data = Product::join('product_variants', 'products.id', 'product_variants.product_id')
                ->select('products.id', 'products.name', 'products.is_variant', 'product_variants.id as product_variant_id', 'product_variants.item_code')
                ->where([
                    ['product_variants.item_code', $product_code[0]],
                    ['products.is_active', true]
                ])->first();
        }

        $product            = [];
        $product[]          = $lims_product_data->name;
        $product_variant_id = null;

        if ($lims_product_data->is_variant) {
            $product[]          = $lims_product_data->item_code;
            $product_variant_id = $lims_product_data->product_variant_id;
        } else {
            $product[] = $lims_product_data->code;
        }

        $product[] = $lims_product_data->id;
        $product[] = $product_variant_id;
        $product[] = $product_info[1];

        $quantity = explode("|", $request['data']);
        if (count($quantity) >= 3) {
            $product[] = $quantity[2];
        }

        return $product;
    }

    public function create()
    {
        $lims_warehouse_list               = Warehouse::where('is_active', true)->get();
        $lims_product_list_without_variant = $this->productWithoutVariant();
        $lims_product_list_with_variant    = $this->productWithVariant();

        return view('backend.damage.create', compact(
            'lims_warehouse_list',
            'lims_product_list_without_variant',
            'lims_product_list_with_variant'
        ));
    }

    public function productWithoutVariant()
    {
        return Product::ActiveStandard()->select('id', 'name', 'code')
            ->where('is_batch', false)->where('is_imei', false)
            ->whereNull('is_variant')->get();
    }

    public function productWithVariant()
    {
        return Product::join('product_variants', 'products.id', 'product_variants.product_id')
            ->ActiveStandard()
            ->where('products.is_batch', false)->where('products.is_imei', false)
            ->whereNotNull('is_variant')
            ->select('products.id', 'products.name', 'product_variants.item_code')
            ->orderBy('position')
            ->get();
    }

    public function store(Request $request)
    {
        try {
            DB::beginTransaction();

            $data = $request->except('document');

            $this->assertDamageStockIdentities(
                $data['product_id'],
                $data['product_code'],
                (int) $data['warehouse_id'],
                $data['product_variant_id'] ?? [],
                $data['product_batch_id'] ?? [],
                $data['imei_number'] ?? []
            );

            $data['reference_no'] = app(\App\Services\InvoiceService::class)->generateInvoiceName('dmg-', false, true);
            $data['user_id']      = Auth::id();

            $document = $request->document;
            if ($document) {
                $documentName = $document->getClientOriginalName();
                $document->move(public_path('documents/damage_stock'), $documentName);
                $data['document'] = $documentName;
            }

            $lims_damage_data = DamageStock::create($data);

            $product_id   = $data['product_id'];
            $product_code = $data['product_code'];
            $qty          = $data['qty'];
            $unit_cost    = isset($data['unit_cost']) ? $data['unit_cost'] : [];
            $variantIds   = $data['product_variant_id'] ?? [];
            $batchIds     = $data['product_batch_id'] ?? [];
            $imeiNumbers  = $data['imei_number'] ?? [];

            foreach ($product_id as $key => $pro_id) {
                if (!is_numeric($qty[$key] ?? null) || (float) $qty[$key] <= 0) {
                    throw new \RuntimeException('Damage quantity must be greater than zero.');
                }
                $lims_product_data = Product::whereKey($pro_id)->lockForUpdate()->firstOrFail();

                $variant_id = filled($variantIds[$key] ?? null) ? (int) $variantIds[$key] : null;
                $batchId = filled($batchIds[$key] ?? null) ? (int) $batchIds[$key] : null;
                $imeiNumber = trim((string) ($imeiNumbers[$key] ?? '')) ?: null;

                if ($lims_product_data->is_variant) {
                    $lims_product_variant_data = ProductVariant::select('id', 'variant_id', 'qty')
                        ->where('product_id', $pro_id)
                        ->where('variant_id', $variant_id)
                        ->lockForUpdate()->firstOrFail();

                    if ((float) $lims_product_variant_data->qty + 0.000001 < (float) $qty[$key]) {
                        throw new \RuntimeException('Insufficient Damage Stock variant quantity.');
                    }

                    // Always minus for damage
                    $lims_product_variant_data->qty -= $qty[$key];
                    $lims_product_variant_data->save();
                    $variant_id = (int) $lims_product_variant_data->variant_id;
                } else {
                    $variant_id = null;
                }

                $warehouseQuery = Product_Warehouse::where('product_id', $pro_id)
                    ->where('warehouse_id', $data['warehouse_id']);
                $variant_id ? $warehouseQuery->where('variant_id', $variant_id) : $warehouseQuery->whereNull('variant_id');
                $batchId ? $warehouseQuery->where('product_batch_id', $batchId) : $warehouseQuery->whereNull('product_batch_id');
                $lims_product_warehouse_data = $warehouseQuery->lockForUpdate()->firstOrFail();

                if ($lims_product_data->is_imei) {
                    if ((float) $qty[$key] !== 1.0 || !$imeiNumber) {
                        throw new \RuntimeException('Each damaged IMEI/serial item must have quantity 1 and a selected identity.');
                    }
                    $availableImeis = array_values(array_filter(array_map('trim', explode(',', (string) $lims_product_warehouse_data->imei_number))));
                    $imeiIndex = array_search($imeiNumber, $availableImeis, true);
                    if ($imeiIndex === false) {
                        throw new \RuntimeException('The selected IMEI/serial number is not available in this warehouse.');
                    }
                    unset($availableImeis[$imeiIndex]);
                    $lims_product_warehouse_data->imei_number = implode(',', $availableImeis);
                }

                if ((float) $lims_product_data->qty + 0.000001 < (float) $qty[$key]
                    || (float) $lims_product_warehouse_data->qty + 0.000001 < (float) $qty[$key]) {
                    throw new \RuntimeException('Insufficient Damage Stock quantity.');
                }

                // Always minus for damage (no action column)
                $lims_product_data->qty              -= $qty[$key];
                $lims_product_warehouse_data->qty    -= $qty[$key];

                $lims_product_data->save();
                $lims_product_warehouse_data->save();

                $product_damage                    = [];
                $product_damage['product_id']      = $pro_id;
                $product_damage['variant_id']       = $variant_id;
                $product_damage['damage_stock_id']  = $lims_damage_data->id;
                $product_damage['qty']              = $qty[$key];
                if ($this->supportsDamageIdentityColumns()) {
                    $product_damage['product_batch_id'] = $batchId;
                    $product_damage['imei_number']      = $imeiNumber;
                }
                if (isset($unit_cost[$key]))
                    $product_damage['unit_cost'] = $unit_cost[$key];

                $line = ProductDamageStock::create($product_damage);
                $allocation = app(\App\Services\ImportCostAllocationService::class)->allocateInventoryConsumption(
                    'damage', (int) $lims_damage_data->id, (string) $line->id,
                    (int) $data['warehouse_id'], (int) $pro_id, $variant_id, $batchId,
                    (float) $qty[$key], (float) ($unit_cost[$key] ?? 0)
                );
                $line->unit_cost = round($allocation['total_cost'] / (float) $qty[$key], 4);
                $line->save();
            }

            $accounting = app(AccountingService::class)->recordDamageStock($lims_damage_data);
            if (!$accounting->isSuccess()) {
                throw new \RuntimeException($accounting->getMessage() ?: 'Damage stock accounting failed.');
            }

            DB::commit();
            return redirect('damage-stock')->with('message', __('db.Data inserted successfully'));

        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Damage stock creation failed', ['message' => $e->getMessage(), 'exception' => $e]);
            return redirect('damage-stock')->with('not_permitted', __('db.generic_error_please_try_again'));
        }
    }

    public function edit($id)
    {
        $lims_damage_data         = DamageStock::findOrFail($id);
        $lims_product_damage_data = ProductDamageStock::where('damage_stock_id', $id)->get();
        $lims_warehouse_list      = Warehouse::where('is_active', true)->get();

        return view('backend.damage.edit', compact(
            'lims_damage_data',
            'lims_warehouse_list',
            'lims_product_damage_data'
        ));
    }

    public function update(Request $request, $id)
    {
        try {
            DB::beginTransaction();

            $data             = $request->except('document');
            $lims_damage_data = DamageStock::findOrFail($id);

            $accountingReversal = app(AccountingService::class)->reverseTransaction(DamageStock::class, (int) $lims_damage_data->id, '_updated_reversed');
            if (!$accountingReversal->isSuccess()) {
                throw new \RuntimeException($accountingReversal->getMessage() ?: 'Damage stock accounting reversal failed.');
            }

            $this->assertPersistedDamageStockIdentities($lims_damage_data);
            $this->assertDamageStockIdentities(
                $data['product_id'],
                $data['product_code'],
                (int) $data['warehouse_id'],
                $data['product_variant_id'] ?? [],
                $data['product_batch_id'] ?? [],
                $data['imei_number'] ?? []
            );

            $document = $request->document;
            if ($document) {
                $this->fileDelete(public_path('documents/damage_stock/'), $lims_damage_data->document);
                $documentName = $document->getClientOriginalName();
                $document->move(public_path('documents/damage_stock'), $documentName);
                $data['document'] = $documentName;
            }

            $lims_product_damage_data = ProductDamageStock::where('damage_stock_id', $id)->get();

            $product_id         = $data['product_id'];
            $product_variant_id = $data['product_variant_id'] ?? [];
            $product_batch_id   = $data['product_batch_id'] ?? [];
            $imei_number        = $data['imei_number'] ?? [];
            $product_code       = $data['product_code'];
            $qty                = $data['qty'];         // adjust qty (from edit form input)
            $unit_cost          = $data['unit_cost'];
            $old_product_id         = [];
            $old_product_variant_id = [];

            foreach ($qty as $lineQty) {
                if (!is_numeric($lineQty) || (float) $lineQty <= 0) {
                    throw new \RuntimeException('Damage quantity must be greater than zero.');
                }
            }

            // ── STEP 1: Restore পুরনো damage qty → stock বাড়াও ──────
            foreach ($lims_product_damage_data as $key => $product_damage_data) {
                $old_product_id[] = $product_damage_data->product_id;
                $lims_product_data = Product::whereKey($product_damage_data->product_id)->lockForUpdate()->firstOrFail();

                if ($product_damage_data->variant_id) {
                    $lims_product_variant_data = ProductVariant::where([
                        ['product_id', $product_damage_data->product_id],
                        ['variant_id', $product_damage_data->variant_id]
                    ])->lockForUpdate()->firstOrFail();

                    $old_product_variant_id[$key] = $lims_product_variant_data->id;

                    // Restore variant qty (পুরনো damage ছিল minus, তাই restore = plus)
                    $lims_product_variant_data->qty += $product_damage_data->qty;
                    $lims_product_variant_data->save();

                    $lims_product_warehouse_data = Product_Warehouse::where([
                        ['product_id', $product_damage_data->product_id],
                        ['variant_id', $product_damage_data->variant_id],
                        ['warehouse_id', $lims_damage_data->warehouse_id],
                    ]);
                } else {
                    $lims_product_warehouse_data = Product_Warehouse::where([
                        ['product_id', $product_damage_data->product_id],
                        ['warehouse_id', $lims_damage_data->warehouse_id],
                    ])->whereNull('variant_id');
                }
                $product_damage_data->product_batch_id
                    ? $lims_product_warehouse_data->where('product_batch_id', $product_damage_data->product_batch_id)
                    : $lims_product_warehouse_data->whereNull('product_batch_id');
                $lims_product_warehouse_data = $lims_product_warehouse_data->lockForUpdate()->firstOrFail();

                // Restore product & warehouse qty
                $lims_product_data->qty           += $product_damage_data->qty;
                if ($lims_product_warehouse_data) {
                    $lims_product_warehouse_data->qty += $product_damage_data->qty;
                    if ($product_damage_data->imei_number) {
                        $restoredImeis = array_values(array_unique(array_filter(array_merge(
                            array_map('trim', explode(',', (string) $lims_product_warehouse_data->imei_number)),
                            array_map('trim', explode(',', $product_damage_data->imei_number))
                        ))));
                        $lims_product_warehouse_data->imei_number = implode(',', $restoredImeis);
                    }
                    $lims_product_warehouse_data->save();
                }
                $lims_product_data->save();

                // Rebuild every line after restoring the persisted snapshot. This
                // preserves repeated product lines and distinct submitted quantities.
                $product_damage_data->delete();
            }
            app(\App\Services\ImportCostAllocationService::class)
                ->reverseInventoryConsumption('damage', (int) $lims_damage_data->id);

            // ── STEP 2: নতুন qty apply করো → stock কমাও ─────────────
            foreach ($product_id as $key => $pro_id) {
                $lims_product_data = Product::whereKey($pro_id)->lockForUpdate()->firstOrFail();

                $variant_id = filled($product_variant_id[$key] ?? null) ? (int) $product_variant_id[$key] : null;
                $batchId = filled($product_batch_id[$key] ?? null) ? (int) $product_batch_id[$key] : null;
                $imeiNumber = trim((string) ($imei_number[$key] ?? '')) ?: null;

                if ($lims_product_data->is_variant) {
                    $lims_product_variant_data = ProductVariant::select('id', 'variant_id', 'qty')
                        ->where('product_id', $pro_id)
                        ->where('variant_id', $variant_id)
                        ->lockForUpdate()->firstOrFail();

                    if ((float) $lims_product_variant_data->qty + 0.000001 < (float) $qty[$key]) {
                        throw new \RuntimeException('Insufficient Damage Stock variant quantity.');
                    }

                    // নতুন damage qty deduct
                    $lims_product_variant_data->qty -= $qty[$key];
                    $lims_product_variant_data->save();

                    $variant_id = $lims_product_variant_data->variant_id;
                } else {
                    $variant_id = null;
                }

                $warehouseQuery = Product_Warehouse::where('product_id', $pro_id)
                    ->where('warehouse_id', $data['warehouse_id']);
                $variant_id ? $warehouseQuery->where('variant_id', $variant_id) : $warehouseQuery->whereNull('variant_id');
                $batchId ? $warehouseQuery->where('product_batch_id', $batchId) : $warehouseQuery->whereNull('product_batch_id');
                $lims_product_warehouse_data = $warehouseQuery->lockForUpdate()->firstOrFail();

                if ($lims_product_data->is_imei) {
                    if ((float) $qty[$key] !== 1.0 || !$imeiNumber) {
                        throw new \RuntimeException('Each damaged IMEI/serial item must have quantity 1 and a selected identity.');
                    }
                    $availableImeis = array_values(array_filter(array_map('trim', explode(',', (string) $lims_product_warehouse_data->imei_number))));
                    $imeiIndex = array_search($imeiNumber, $availableImeis, true);
                    if ($imeiIndex === false) {
                        throw new \RuntimeException('The selected IMEI/serial number is not available in this warehouse.');
                    }
                    unset($availableImeis[$imeiIndex]);
                    $lims_product_warehouse_data->imei_number = implode(',', $availableImeis);
                }


                if ((float) $lims_product_data->qty + 0.000001 < (float) $qty[$key]
                    || (float) $lims_product_warehouse_data->qty + 0.000001 < (float) $qty[$key]) {
                    throw new \RuntimeException('Insufficient Damage Stock quantity.');
                }

                // নতুন damage qty warehouse থেকে deduct
                $lims_product_data->qty -= $qty[$key];
                if ($lims_product_warehouse_data) {
                    $lims_product_warehouse_data->qty -= $qty[$key];
                    $lims_product_warehouse_data->save();
                }
                $lims_product_data->save();

                // ── STEP 3: product_damage_stocks update বা create ───
                $product_damage = [
                    'product_id'      => $pro_id,
                    'variant_id'      => $variant_id,
                    'damage_stock_id' => $id,
                    'unit_cost'       => $unit_cost[$key],
                    'qty'             => $qty[$key],
                ];
                if ($this->supportsDamageIdentityColumns()) {
                    $product_damage['product_batch_id'] = $batchId;
                    $product_damage['imei_number'] = $imeiNumber;
                }

                $line = ProductDamageStock::create($product_damage);
                $allocation = app(\App\Services\ImportCostAllocationService::class)->allocateInventoryConsumption(
                    'damage', (int) $lims_damage_data->id, (string) $line->id,
                    (int) $data['warehouse_id'], (int) $pro_id, $variant_id, $batchId,
                    (float) $qty[$key], (float) ($unit_cost[$key] ?? 0)
                );
                $line->unit_cost = round($allocation['total_cost'] / (float) $qty[$key], 4);
                $line->save();
            }

            $lims_damage_data->update($data);
            $accounting = app(AccountingService::class)->recordDamageStock($lims_damage_data->fresh(), 'damage_stock_updated');
            if (!$accounting->isSuccess()) {
                throw new \RuntimeException($accounting->getMessage() ?: 'Damage stock accounting repost failed.');
            }

            DB::commit();
            return redirect('damage-stock')->with('message', __('db.Data updated successfully'));

        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect('damage-stock')->with('not_permitted', 'Error: ' . $e->getMessage());
        }
    }

    public function deleteBySelection(Request $request)
    {
        $damageIds = (array) $request->input('damageIdArray', []);
        $documents = [];
        DB::transaction(function () use ($damageIds, &$documents) {
            foreach ($damageIds as $id) {
                $lims_damage_data = DamageStock::whereKey($id)->lockForUpdate()->firstOrFail();
                $this->assertPersistedDamageStockIdentities($lims_damage_data);
                $reversal = app(AccountingService::class)->reverseTransaction(DamageStock::class, (int) $lims_damage_data->id, '_deleted');
                if (!$reversal->isSuccess()) {
                    throw new \RuntimeException($reversal->getMessage() ?: 'Damage stock accounting reversal failed.');
                }
                $documents[] = $lims_damage_data->document;
                $this->restoreAndDeleteDamageLines($lims_damage_data);
                $lims_damage_data->delete();
            }
        }, 3);
        foreach ($documents as $document) {
            $this->fileDelete(public_path('documents/damage_stock/'), $document);
        }
        return 'Data deleted successfully';
    }

    public function destroy($id)
    {
        $document = null;
        DB::transaction(function () use ($id, &$document) {
            $lims_damage_data = DamageStock::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertPersistedDamageStockIdentities($lims_damage_data);
            $reversal = app(AccountingService::class)->reverseTransaction(DamageStock::class, (int) $lims_damage_data->id, '_deleted');
            if (!$reversal->isSuccess()) {
                throw new \RuntimeException($reversal->getMessage() ?: 'Damage stock accounting reversal failed.');
            }
            $document = $lims_damage_data->document;
            $this->restoreAndDeleteDamageLines($lims_damage_data);
            $lims_damage_data->delete();
        }, 3);
        $this->fileDelete(public_path('documents/damage_stock/'), $document);
        return redirect('damage-stock')->with('not_permitted', __('db.Data deleted successfully'));
    }

    private function restoreAndDeleteDamageLines(DamageStock $damage): void
    {
        $lines = ProductDamageStock::where('damage_stock_id', $damage->id)->lockForUpdate()->get();
        foreach ($lines as $line) {
            $product = Product::whereKey($line->product_id)->lockForUpdate()->firstOrFail();
            $stockQuery = Product_Warehouse::where('product_id', $line->product_id)
                ->where('warehouse_id', $damage->warehouse_id);
            $line->variant_id ? $stockQuery->where('variant_id', $line->variant_id) : $stockQuery->whereNull('variant_id');
            $line->product_batch_id ? $stockQuery->where('product_batch_id', $line->product_batch_id) : $stockQuery->whereNull('product_batch_id');
            $warehouse = $stockQuery->lockForUpdate()->firstOrFail();
            if ($line->variant_id) {
                $variant = ProductVariant::where('product_id', $line->product_id)
                    ->where('variant_id', $line->variant_id)->lockForUpdate()->firstOrFail();
                $variant->increment('qty', $line->qty);
            }
            $product->increment('qty', $line->qty);
            $warehouse->increment('qty', $line->qty);
            if ($line->imei_number) {
                $imeis = array_values(array_unique(array_filter(array_merge(
                    array_map('trim', explode(',', (string) $warehouse->imei_number)),
                    array_map('trim', explode(',', $line->imei_number))
                ))));
                $warehouse->imei_number = implode(',', $imeis);
                $warehouse->save();
            }
            $line->delete();
        }
        app(\App\Services\ImportCostAllocationService::class)
            ->reverseInventoryConsumption('damage', (int) $damage->id);
    }

    private function assertDamageStockIdentities(
        array $productIds,
        array $productCodes,
        int $warehouseId,
        array $variantIds = [],
        array $batchIds = [],
        array $imeiNumbers = []
    ): void
    {
        $supportsIdentityColumns = $this->supportsDamageIdentityColumns();

        foreach ($productIds as $key => $productId) {
            $product = Product::findOrFail($productId);
            $variantId = filled($variantIds[$key] ?? null)
                ? (int) $variantIds[$key]
                : ($product->is_variant
                    ? ProductVariant::FindExactProductWithCode($product->id, $productCodes[$key])->value('variant_id')
                    : null);
            $batchId = filled($batchIds[$key] ?? null) ? (int) $batchIds[$key] : null;
            $imeiNumber = trim((string) ($imeiNumbers[$key] ?? '')) ?: null;

            if (($product->is_batch || $product->is_imei) && !$supportsIdentityColumns) {
                throw new \RuntimeException(
                    'Damage Stock requires the pending inventory identity database migration for batch or IMEI products.'
                );
            }

            if ($product->is_batch && !$batchId) {
                throw new \RuntimeException('A batch must be selected for batch-tracked damage stock.');
            }
            if ($product->is_imei && !$imeiNumber) {
                throw new \RuntimeException('An IMEI/serial number must be selected for serialized damage stock.');
            }

            $query = Product_Warehouse::where('product_id', $product->id)->where('warehouse_id', $warehouseId);
            $variantId ? $query->where('variant_id', $variantId) : $query->whereNull('variant_id');
            $batchId ? $query->where('product_batch_id', $batchId) : $query->whereNull('product_batch_id');
            if ($query->count() !== 1) {
                throw new \RuntimeException('Damage Stock warehouse inventory identity is missing or ambiguous.');
            }
        }
    }

    private function supportsDamageIdentityColumns(): bool
    {
        return Schema::hasColumn('product_damage_stocks', 'product_batch_id')
            && Schema::hasColumn('product_damage_stocks', 'imei_number');
    }

    private function assertPersistedDamageStockIdentities(DamageStock $damage): void
    {
        foreach (ProductDamageStock::where('damage_stock_id', $damage->id)->get() as $line) {
            $product = Product::findOrFail($line->product_id);
            if ($product->is_batch && !$line->product_batch_id) {
                throw new \RuntimeException('Persisted damage stock is missing its batch identity.');
            }
            if ($product->is_imei && !$line->imei_number) {
                throw new \RuntimeException('Persisted damage stock is missing its IMEI/serial identity.');
            }
        }
    }

    private function assertSoleWarehouseRow(int $productId, int $warehouseId, ?int $variantId): void
    {
        $query = Product_Warehouse::where('product_id', $productId)->where('warehouse_id', $warehouseId);
        $variantId ? $query->where('variant_id', $variantId) : $query->whereNull('variant_id');
        $count = $query->count();
        if ($count !== 1) {
            throw new \RuntimeException($count === 0
                ? 'Damage Stock warehouse stock tuple is missing.'
                : 'Damage Stock warehouse stock identity is ambiguous.');
        }
    }
}

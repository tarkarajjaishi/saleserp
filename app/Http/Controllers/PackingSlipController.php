<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Sale;
use App\Models\Product_Sale;
use App\Models\PackingSlip;
use App\Models\PackingSlipProduct;
use App\Models\Product;
use App\Models\Product_Warehouse;
use App\Models\Variant;
use App\Models\ProductVariant;
use App\Models\Delivery;
use DB;

class PackingSlipController extends Controller
{
	public function index()
	{
		return view('backend.packing_slip.index');
	}

	public function packingSlipData(Request $request)
    {
        $columns = array(
        	1 => 'reference_no',
            4 => 'amount',
        );

        $baseQuery = PackingSlip::query()
            ->join('sales', 'packing_slips.sale_id', '=', 'sales.id')
            ->whereNull('sales.deleted_at')
            ->select('packing_slips.*');
        app(\App\Services\WarehouseAccessService::class)->scope($baseQuery, 'sales.warehouse_id');
        $totalData = (clone $baseQuery)->count();
        $totalFiltered = $totalData;

        if($request->input('length') != -1)
            $limit = $request->input('length');
        else
            $limit = $totalData;
        $start = $request->input('start');
        $order = 'packing_slips.'.$columns[$request->input('order.0.column')];
        $dir = $request->input('order.0.dir');
        if(empty($request->input('search.value'))) {
            $packing_slips = (clone $baseQuery)->with('sale', 'delivery', 'products')->offset($start)
                    ->limit($limit)
                    ->orderBy(DB::raw('CAST('.$order.' AS SIGNED)'), $dir)
                    ->get();
        }
        else
        {
            $search = $request->input('search.value');
            if($search[0] == 'p' || $search[0] == 'P')
                $search = substr($search, 1);
            elseif($search[0] == 'n' || $search[0] == 'N')
                $search = strtoupper($search);

            $packing_slips = PackingSlip::select('packing_slips.*')
                        ->with('sale', 'delivery', 'products')
                        ->join('sales', 'packing_slips.sale_id', '=', 'sales.id')
                        ->whereNull('sales.deleted_at')
                        ->where('packing_slips.reference_no', 'LIKE', "%{$search}%")
                        ->orwhere('sales.reference_no', 'LIKE', "%{$search}%")
                        ->offset($start)
                        ->limit($limit)
                        ->orderBy(DB::raw('CAST('.$order.' AS SIGNED)'), $dir)
                        ->get();

            $packing_slips = $packing_slips->filter(function ($packingSlip) {
                app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $packingSlip->sale->warehouse_id);
                return true;
            })->values();

            $totalFiltered = PackingSlip::
            				join('sales', 'packing_slips.sale_id', '=', 'sales.id')
                            ->whereNull('sales.deleted_at')
	                        ->where('packing_slips.reference_no', 'LIKE', "%{$search}%")
	                        ->orwhere('sales.reference_no', 'LIKE', "%{$search}%")
	                        ->count();
        }

        $data = array();

        if(!empty($packing_slips))
        {
            foreach ($packing_slips as $key => $packing_slip)
            {
                $nestedData['id'] = $packing_slip->id;
                $nestedData['reference'] = 'P' . $packing_slip->reference_no ?? 'N/A';
                $nestedData['sale_reference'] = $packing_slip->sale->reference_no ?? 'N/A';
                $nestedData['delivery_reference'] = $packing_slip->delivery->reference_no ?? 'N/A';
                //$nestedData['delivery_reference'] = 'j';
                $nestedData['amount'] = $packing_slip->amount;
                $nestedData['item_list'] = '';
                $packing_slip_product = PackingSlipProduct::where([
                    ['packing_slip_id', $packing_slip->id],
                ])->get();
                foreach($packing_slip->products as $index => $product) {
                    $variant_id = $packing_slip_product[$index]->variant_id;
                    if($variant_id){
                        $variant = Variant::find($variant_id);
                        $product->name .= ' ['.$variant->name.']';
                    }
                    if($index)
                        $nestedData['item_list'] .= ', '.$product->name;
                    else
                        $nestedData['item_list'] = $product->name;
                }

                if ($packing_slip->status == 'In Transit')
                    $nestedData['status'] = '<div class="badge badge-warning">'.$packing_slip->status.'</div>';
                elseif ($packing_slip->status == 'Cancelled' || $packing_slip->status == 'Pending')
                    $nestedData['status'] = '<div class="badge badge-danger">'.$packing_slip->status.'</div>';
                else
                    $nestedData['status'] = '<div class="badge badge-success">'.$packing_slip->status.'</div>';

                $nestedData['options'] = '<div class="btn-group">
                                            <a target="_blank" class="btn btn-sm btn-primary" href="'.route('sale.invoice', $packing_slip->sale->id).'" title="Generate Invoice"><i class="ti ti-document-new"></i></a>&nbsp;&nbsp;
                                            <a target="_blank" class="btn btn-sm btn-dark" href="'.route('packingSlip.genInvoice', $packing_slip->id).'" title="Generate Shipping Label"><i class="ti ti-ticket"></i></a>&nbsp;&nbsp;';
                $nestedData['options'] .= '<form action="' . route("packingSlip.delete", $packing_slip->id) . '" method="POST">'.csrf_field().'' . method_field("DELETE") . '
                            <button type="submit" class="btn btn-danger btn-sm" data-confirm-message="' . __('db.Are you sure want to delete?') . '"><i class="ti ti-trash"></i> </button>
                        </form>
                    </div>';

                $data[] = $nestedData;
            }
        }
        $json_data = array(
            "draw"            => intval($request->input('draw')),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        );

        echo json_encode($json_data);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'sale_id' => ['required', 'integer', 'exists:sales,id'],
            'amount' => ['required', 'numeric', 'min:0'],
            'is_packing' => ['required', 'array', 'min:1'],
            'is_packing.*' => ['required', 'string'],
        ]);
    	// return dd($data);
    	$packing_slip = PackingSlip::latest()->first();
        if(in_array('ecommerce',explode(',', config('addons'))))
    	    $sale = Sale::with('customer')->whereNull('deleted_at')->select('id', 'sale_status', 'customer_id', 'warehouse_id', 'shipping_name', 'shipping_address', 'shipping_city', 'shipping_country', 'sale_type')->find($data['sale_id']);
        else
            $sale = Sale::with('customer')->whereNull('deleted_at')->select('id', 'sale_status', 'customer_id', 'warehouse_id')->find($data['sale_id']);

        if ($sale) {
            app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $sale->warehouse_id);
            try {
                app(\App\Services\ZatcaIntegrationService::class)->assertExistingSaleCanEnterFiscalStatus($sale);
            } catch (\App\Exceptions\ZatcaPhase2WorkflowUnavailable|\App\Exceptions\SaleValidationException $exception) {
                return redirect()->back()->with('not_permitted', $exception->getMessage());
            }
        }

        if($packing_slip)
    		$reference_no = $packing_slip->reference_no + 1;
    	else
    		$reference_no = 1001;

        DB::beginTransaction();
        try {
            $packing_slip = PackingSlip::create([
                                "reference_no" => $reference_no,
                                "sale_id" => $data['sale_id'],
                                "amount" => $data['amount'],
                                "status" => "Pending"
                            ]);
            
            foreach ($data['is_packing'] as $key => $product_info) {
                $product_info = explode("|", $product_info);
                $product_id = $product_info[0];
                $variant_id = $product_info[1];
                if(!$variant_id) {
                    if($sale->sale_type == 'online')
                        $variant_id = 0;
                    else
                        $variant_id = NULL;
                }

                PackingSlipProduct::create([
                    "packing_slip_id" => $packing_slip->id,
                    "product_id" => $product_id,
                    "variant_id" => $variant_id
                ]);
                $product_sale_data = Product_Sale::where([
                    ['sale_id', $data['sale_id']],
                    ['product_id', $product_id],
                    ['variant_id', $variant_id]
                ])->lockForUpdate()->first();

                if (!$product_sale_data || $product_sale_data->is_packing) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'is_packing' => 'A selected sale line is invalid or has already been packed.',
                    ]);
                }

                $product_sale_data->update(['is_packing' => true]);
                //deduct product quantity
                $product_data = Product::select('id', 'type', 'qty', 'unit_id', 'product_list', 'variant_list', 'price_list', 'qty_list', 'combo_unit_id')->lockForUpdate()->find($product_id);
                $stockQuantity = $this->baseQuantity($product_sale_data);
                if($product_data->type == 'combo') {
                    $this->moveComboStock($product_data, (int) $sale->warehouse_id, $stockQuantity, -1);
                }
                elseif($product_data->type == 'standard') {
                    //deduct qty from product_warehouses table
                    $product_warehouse_data = Product_Warehouse::where([
                        ['product_id', $product_data->id],
                        ['warehouse_id', $sale->warehouse_id],
                        ['variant_id', $variant_id],
                    ])->lockForUpdate()->first();
                    if($product_warehouse_data) {
                        $product_warehouse_data->qty -= $stockQuantity;
                        $product_warehouse_data->save();
                    }
                    //deduct qty from product_variants table
                    if($variant_id) {
                        $product_vaiant_data = ProductVariant::where([
                            ['product_id', $product_id],
                            ['variant_id', $variant_id]
                        ])->lockForUpdate()->first();
                        $product_vaiant_data->qty -= $stockQuantity;
                        $product_vaiant_data->save();
                    }
                    //deduct qty from products table
                    $product_data->qty -= $stockQuantity;
                    $product_data->save();
                }
            }
            
            $delivery = Delivery::where('sale_id', $sale->id)->first();
            if(!$delivery) {
                //creating a new delivery
                $delivery = new Delivery();
                $delivery->reference_no = app(\App\Services\InvoiceService::class)->generateInvoiceName('dr-', false, true);
                $delivery->sale_id = $sale->id;
                $delivery->user_id = \Auth::id();
                if($sale->shipping_address) {
                    $delivery->address = $sale->shipping_address;
                    if($sale->shipping_city)
                        $delivery->address .= ', '.$sale->shipping_city;
                    if($sale->shipping_country)
                        $delivery->address .= ', '.$sale->shipping_country;
                }
                elseif($sale->customer->address)
                    $delivery->address = $sale->customer->address;
                else
                    $delivery->address = 'No address available';
                if($sale->shipping_name) {
                    $delivery->recieved_by = $sale->shipping_name;
                }
                $delivery->status = 1;
                $delivery->packing_slip_ids = $packing_slip->id;
                $delivery->save();
            }
            else {
                $delivery->packing_slip_ids .= ','.$packing_slip->id;
                $delivery->save();
            }
            //updating packing slip
            $packing_slip->delivery_id = $delivery->id;
            $packing_slip->save();
            //updating sale status
            $sale->sale_status = 5;
            $sale->save();
            DB::commit();
        }
        catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            return response()->json(['errors' => $e->errors()], 422);
        }
        catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    	return redirect()->back()->with('message', __('db.Packing slip created successfully'));
    }
    public function genInvoice($id)
    {
        $packing_slip = PackingSlip::with('sale.customer', 'sale.warehouse')->findOrFail($id);
        $sale = $packing_slip->sale;
        abort_if($sale === null, 404);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $sale->warehouse_id);
        $packing_slip_product_data = PackingSlipProduct::where('packing_slip_id', $id)->get();
        return view('backend.packing_slip.invoice', compact('sale', 'packing_slip_product_data'));
    }

    public function delete($id)
    {
        $packing_slip_data = PackingSlip::with('sale')->find($id);
        abort_unless($packing_slip_data?->sale, 404);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $packing_slip_data->sale->warehouse_id);
        if ($packing_slip_data?->sale && app(\App\Services\ZatcaIntegrationService::class)
            ->isSourceLocked('sale', (int) $packing_slip_data->sale_id)) {
            return redirect()->back()->with('not_permitted',
                'This sale has a Phase 2 fiscal invoice. Deleting its packing slip would change the issued sale and stock; use the reviewed return/credit-note workflow instead.');
        }
        DB::transaction(function () use ($packing_slip_data, $id) {
        $packing_slip_product_data = PackingSlipProduct::where('packing_slip_id', $id)->lockForUpdate()->get();
        foreach($packing_slip_product_data as $packingSlipProduct) {
            $product_data = Product::whereKey($packingSlipProduct->product_id)->lockForUpdate()->firstOrFail();
            $product_sale_data = Product_Sale::where([
                ['sale_id', $packing_slip_data->sale_id],
                ['product_id', $packingSlipProduct->product_id],
                ['variant_id', $packingSlipProduct->variant_id]
            ])->firstOrFail();
            $product_warehouse_data = Product_Warehouse::where([
                ['product_id', $packingSlipProduct->product_id],
                ['warehouse_id', $packing_slip_data->sale->warehouse_id],
                ['variant_id', $packingSlipProduct->variant_id]
            ])->lockForUpdate()->first();

            $stockQuantity = $this->baseQuantity($product_sale_data);
            if ($product_data->type === 'combo') {
                $this->moveComboStock($product_data, (int) $packing_slip_data->sale->warehouse_id, $stockQuantity, 1);
                $product_sale_data->is_packing = 0;
                $product_sale_data->save();
                $packingSlipProduct->delete();
                continue;
            }

            abort_unless($product_warehouse_data, 422, 'Warehouse stock record is missing for the packed product.');

            if($packingSlipProduct->variant_id) {
                $product_variant_data = ProductVariant::where([
                    ['product_id', $packingSlipProduct->product_id],
                    ['variant_id', $packingSlipProduct->variant_id]
                ])->lockForUpdate()->first();
                $product_variant_data->qty += $stockQuantity;
                $product_variant_data->save();
            }

            $product_warehouse_data->qty += $stockQuantity;
            $product_warehouse_data->save();

            $product_data->qty += $stockQuantity;
            $product_data->save();

            $product_sale_data->is_packing = 0;
            $product_sale_data->save();

            $packingSlipProduct->delete();
        }
        $packing_slip_data->sale->sale_status = 2;
        $packing_slip_data->sale->save();
        $delivery_data = Delivery::where('sale_id', $packing_slip_data->sale_id)->first();
        if($delivery_data) {
            $delivery_data->delete();
        }
        $packing_slip_data->delete();
        });
        return redirect()->back()->with('message', __('db.Packing Slip deletes successfully'));
    }

    private function baseQuantity(Product_Sale $line): float
    {
        $quantity = (float) $line->qty;
        if (!$line->sale_unit_id) return $quantity;
        $unit = \App\Models\Unit::findOrFail($line->sale_unit_id);
        if ($unit->operator === '*') return $quantity * (float) $unit->operation_value;
        if ($unit->operator === '/') return $quantity / (float) $unit->operation_value;
        return $quantity;
    }

    private function moveComboStock(Product $combo, int $warehouseId, float $comboQuantity, int $direction): void
    {
        $productIds = explode(',', (string) $combo->product_list);
        $variantIds = $combo->variant_list ? explode(',', (string) $combo->variant_list) : [];
        $quantities = explode(',', (string) $combo->qty_list);
        $unitIds = $combo->combo_unit_id ? explode(',', (string) $combo->combo_unit_id) : [];
        foreach ($productIds as $index => $productId) {
            $child = Product::whereKey((int) $productId)->lockForUpdate()->firstOrFail();
            $componentQuantity = (float) ($quantities[$index] ?? 0);
            if (!empty($unitIds[$index]) && (int) $unitIds[$index] !== (int) $child->unit_id) {
                $unit = \App\Models\Unit::findOrFail((int) $unitIds[$index]);
                if ($unit->operator === '*') $componentQuantity *= (float) $unit->operation_value;
                elseif ($unit->operator === '/') $componentQuantity /= (float) $unit->operation_value;
            }
            $delta = $comboQuantity * $componentQuantity * $direction;
            $variantId = !empty($variantIds[$index]) ? (int) $variantIds[$index] : null;
            $warehouseStock = Product_Warehouse::where('warehouse_id', $warehouseId)
                ->where('product_id', $child->id)
                ->where('variant_id', $variantId)
                ->lockForUpdate()
                ->firstOrFail();
            $child->qty += $delta;
            $warehouseStock->qty += $delta;
            if ($child->qty < 0 || $warehouseStock->qty < 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['is_packing' => 'Combo component stock is insufficient.']);
            }
            $child->save();
            $warehouseStock->save();
            if ($variantId) {
                $variant = ProductVariant::where('product_id', $child->id)->where('variant_id', $variantId)->lockForUpdate()->firstOrFail();
                $variant->qty += $delta;
                if ($variant->qty < 0) throw \Illuminate\Validation\ValidationException::withMessages(['is_packing' => 'Combo variant stock is insufficient.']);
                $variant->save();
            }
        }
    }
}

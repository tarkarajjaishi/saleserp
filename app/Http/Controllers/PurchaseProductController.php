<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Currency;
use App\Models\GeneralSetting;
use App\Models\Product;
use App\Models\Tax;
use App\Models\Unit;
use App\Services\PurchaseAmountCalculator;
use App\Services\UnitConversionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Creates a catalogue item without leaving or posting the in-progress purchase. */
class PurchaseProductController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:products-add');
        $this->middleware('permission:purchases-add|purchases-edit');
    }

    public function options(): JsonResponse
    {
        $currency = Currency::find(GeneralSetting::latest()->value('currency'));
        return response()->json([
            'can_create' => true,
            'base_currency' => $currency ? ['id' => $currency->id, 'code' => $currency->code] : null,
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'units' => Unit::where('is_active', true)->orderBy('unit_name')
                ->get(['id', 'unit_name', 'unit_code', 'base_unit', 'operator', 'operation_value']),
            'taxes' => Tax::where('is_active', true)->orderBy('name')->get(['id', 'name', 'rate']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        foreach (['name', 'code'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'code' => ['required', 'string', 'max:191', 'regex:/^[^\s<>"|\x00-\x1F]+$/u',
                Rule::unique('products', 'code')->where('is_active', 1)],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', 1)],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', 1)],
            'purchase_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('is_active', 1)],
            'sale_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('is_active', 1)],
            'cost' => ['required', 'numeric', 'decimal:0,10', 'regex:/^(?:[0-9]+(?:\.[0-9]{0,10})?|\.[0-9]{1,10})$/D', 'min:0', 'max:9999999999'],
            'price' => ['required', 'numeric', 'decimal:0,10', 'regex:/^(?:[0-9]+(?:\.[0-9]{0,10})?|\.[0-9]{1,10})$/D', 'min:0', 'max:9999999999'],
            'tax_id' => ['nullable', 'integer', Rule::exists('taxes', 'id')->where('is_active', 1)],
            'tax_method' => ['required', Rule::in([1, 2])],
        ]);

        $base = Unit::findOrFail($data['unit_id']);
        if (!empty($base->base_unit)) {
            throw ValidationException::withMessages(['unit_id' => __('Choose a base unit for the product.')]);
        }
        $data['purchase_unit_id'] = $data['purchase_unit_id'] ?? $base->id;
        $data['sale_unit_id'] = $data['sale_unit_id'] ?? $base->id;
        $units = app(UnitConversionService::class);
        $productUnits = (object) ['unit_id' => (int) $base->id];
        foreach (['unit_id', 'purchase_unit_id', 'sale_unit_id'] as $field) {
            $units->resolveForProduct($productUnits, (int) $data[$field], $field);
        }

        $calculator = app(PurchaseAmountCalculator::class);
        $data['cost'] = $calculator->number($data['cost'], 'Product cost');
        $data['price'] = $calculator->number($data['price'], 'Product price');
        $difference = bcsub($data['price'], $data['cost'], PurchaseAmountCalculator::WORK_SCALE);
        $margin = bccomp($data['cost'], '0', PurchaseAmountCalculator::UNIT_SCALE) > 0
            ? bcmul(bcdiv($difference, $data['cost'], PurchaseAmountCalculator::WORK_SCALE), '100', PurchaseAmountCalculator::WORK_SCALE)
            : null;
        // A percentage is undefined at zero cost and can overflow for tiny
        // costs. An exact flat margin represents the same selling price.
        $data['profit_margin_type'] = $margin !== null
            && bccomp(ltrim($margin, '-'), PurchaseAmountCalculator::MAX_AMOUNT, PurchaseAmountCalculator::WORK_SCALE) <= 0
            ? 'percentage' : 'flat';
        $data['profit_margin'] = $calculator->round(
            $data['profit_margin_type'] === 'percentage' ? $margin : $difference,
            PurchaseAmountCalculator::UNIT_SCALE
        );

        $product = DB::transaction(function () use ($data) {
            // Recheck in the write transaction, including variant barcodes.
            if (Product::where('code', $data['code'])->where('is_active', 1)->lockForUpdate()->first(['id'])
                || DB::table('product_variants')->join('products', 'products.id', '=', 'product_variants.product_id')
                    ->where('product_variants.item_code', $data['code'])->where('products.is_active', 1)
                    ->lockForUpdate()->first(['product_variants.id'])) {
                throw ValidationException::withMessages(['code' => __('This product code is already in use.')]);
            }

            $product = Product::create([
                'name' => trim($data['name']),
                'code' => $data['code'],
                'type' => 'standard',
                'barcode_symbology' => 'C128',
                'category_id' => $data['category_id'],
                'unit_id' => $data['unit_id'],
                'purchase_unit_id' => $data['purchase_unit_id'],
                'sale_unit_id' => $data['sale_unit_id'],
                'cost' => $data['cost'],
                'price' => $data['price'],
                'profit_margin' => $data['profit_margin'],
                'profit_margin_type' => $data['profit_margin_type'],
                'tax_id' => $data['tax_id'] ?? null,
                'tax_method' => $data['tax_method'],
                'qty' => 0,
                'alert_quantity' => 0,
                'is_active' => 1,
                'is_variant' => 0,
                'is_batch' => 0,
                'is_imei' => 0,
                'is_embeded' => 0,
                'is_diffPrice' => 0,
                'is_recipe' => 0,
                'track_inventory' => 1,
            ]);
            // Stock and financial entries are created only when the purchase is saved.
            return $product;
        }, 3);

        return response()->json([
            'success' => true,
            'product' => [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'lookup_value' => $product->code . ' | ' . $product->name,
            ],
        ], 201);
    }
}

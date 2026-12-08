<?php

namespace Modules\Restaurant\Http\Controllers;

use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\SaleValidationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Restaurant\Services\RestaurantCourseService;

class RestaurantCourseController extends Controller
{
    public function store(Request $request, int $saleId, RestaurantCourseService $courses)
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'product_id' => ['required', 'array', 'min:1', 'max:40'],
            'product_id.*' => ['required', 'integer', 'exists:products,id'],
            'qty' => ['required', 'array'], 'qty.*' => ['required', 'numeric', 'gt:0'],
            'product_code' => ['sometimes', 'array'], 'product_variant_id' => ['sometimes', 'array'],
            'variant_id' => ['sometimes', 'array'], 'product_batch_id' => ['sometimes', 'array'],
            'imei_number' => ['sometimes', 'array'], 'sale_unit' => ['sometimes', 'array'],
            'net_unit_price' => ['sometimes', 'array'], 'discount' => ['sometimes', 'array'],
            'tax_rate' => ['sometimes', 'array'], 'tax' => ['sometimes', 'array'],
            'subtotal' => ['sometimes', 'array'], 'topping_product' => ['sometimes', 'array'],
        ]);
        $count = count($data['product_id']);
        foreach (['qty', 'product_code', 'product_variant_id', 'variant_id', 'product_batch_id', 'imei_number', 'sale_unit', 'net_unit_price', 'discount', 'tax_rate', 'tax', 'subtotal', 'topping_product'] as $field) {
            if (isset($data[$field]) && count($data[$field]) !== $count) {
                throw ValidationException::withMessages([$field => 'Every course line field must align with the product list.']);
            }
        }
        try {
            $result = $courses->append($saleId, $data, Auth::user());
        } catch (SaleValidationException $exception) {
            throw ValidationException::withMessages(['course' => $exception->getMessage()]);
        } catch (IdempotencyConflictException $exception) {
            throw ValidationException::withMessages(['idempotency_key' => $exception->getMessage()]);
        }
        return response()->json(['status' => 'success', 'course' => $result]);
    }
}

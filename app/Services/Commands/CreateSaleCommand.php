<?php

namespace App\Services\Commands;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Version 1 accepts intent, never caller-calculated tax/payment status or tenant selection. */
final class CreateSaleCommand
{
    public static function normalize(array $input): array
    {
        $decimal = ['required', 'regex:/^\d{1,12}(\.\d{1,4})?$/'];
        $rules = [
            'customer_id' => 'required|integer|min:1', 'warehouse_id' => 'required|integer|min:1',
            'biller_id' => 'required|integer|min:1', 'currency_id' => 'required|integer|min:1',
            'exchange_rate' => ['required', 'regex:/^\d{1,12}(\.\d{1,8})?$/', 'gt:0'],
            'cash_register_id' => 'nullable|integer|min:1',
            'shipping_cost' => $decimal, 'order_discount' => $decimal,
            'lines' => 'required|array|min:1|max:100',
            'lines.*' => 'required|array:product_id,product_code,variant_id,product_batch_id,imei_number,unit,quantity,net_unit_price,subtotal,discount',
            'lines.*.product_id' => 'required|integer|min:1',
            'lines.*.product_code' => 'required|string|max:191',
            'lines.*.variant_id' => 'nullable|integer|min:1',
            'lines.*.product_batch_id' => 'nullable|integer|min:1',
            'lines.*.imei_number' => 'nullable|string|max:4000',
            'lines.*.unit' => 'required|string|max:191',
            'lines.*.quantity' => array_merge($decimal, ['gt:0']),
            'lines.*.net_unit_price' => $decimal, 'lines.*.subtotal' => $decimal,
            'lines.*.discount' => $decimal,
            'payments' => 'present|array|max:10',
            'payments.*' => 'required|array:method,amount,account_id,cheque_no',
            'payments.*.method' => 'required|in:cash,cheque,deposit',
            'payments.*.amount' => array_merge($decimal, ['gt:0']),
            'payments.*.account_id' => 'required|integer|min:1',
            'payments.*.cheque_no' => 'nullable|string|max:191',
        ];
        $input += ['shipping_cost' => '0', 'order_discount' => '0', 'payments' => []];
        $allowed = ['customer_id','warehouse_id','biller_id','currency_id','exchange_rate','cash_register_id','shipping_cost','order_discount','lines','payments'];
        if (array_diff(array_keys($input), $allowed)) {
            throw ValidationException::withMessages(['command' => 'Unknown command fields are not supported.']);
        }
        $data = Validator::make($input, $rules)->validate();
        foreach (['customer_id','warehouse_id','biller_id','currency_id'] as $key) $data[$key] = (int) $data[$key];
        $data['cash_register_id'] = isset($data['cash_register_id']) ? (int) $data['cash_register_id'] : null;
        foreach (['shipping_cost','order_discount','exchange_rate'] as $key) $data[$key] = bcadd((string) $data[$key], '0', $key === 'exchange_rate' ? 8 : 4);
        $data['lines'] = array_values($data['lines']);
        foreach ($data['lines'] as &$line) {
            $line += ['variant_id' => null, 'product_batch_id' => null, 'imei_number' => null];
            foreach (['product_id','variant_id','product_batch_id'] as $key) $line[$key] = isset($line[$key]) ? (int) $line[$key] : null;
            foreach (['quantity','net_unit_price','subtotal','discount'] as $key) $line[$key] = bcadd((string) $line[$key], '0', 4);
            foreach (['product_code','unit','imei_number'] as $key) $line[$key] = isset($line[$key]) ? trim($line[$key]) : null;
            ksort($line);
        }
        unset($line);
        $data['payments'] = array_values($data['payments']);
        foreach ($data['payments'] as &$payment) {
            $payment['amount'] = bcadd((string) $payment['amount'], '0', 4);
            $payment['account_id'] = (int) $payment['account_id'];
            $payment['cheque_no'] = isset($payment['cheque_no']) ? trim($payment['cheque_no']) : null;
            if ($payment['method'] === 'cheque' && !$payment['cheque_no']) throw ValidationException::withMessages(['payments' => 'Cheque number required.']);
            if ($payment['method'] !== 'cheque' && $payment['cheque_no']) throw ValidationException::withMessages(['payments' => 'Cheque number requires cheque payment.']);
            ksort($payment);
        }
        unset($payment);
        ksort($data);
        return $data;
    }

    public static function legacy(array $data): array
    {
        $payload = array_intersect_key($data, array_flip(['customer_id','warehouse_id','biller_id','currency_id','exchange_rate','cash_register_id','shipping_cost','order_discount']));
        $payload += ['sale_status' => 1, 'item' => count($data['lines']), 'total_qty' => '0', 'grand_total' => '0'];
        $map = ['product_id'=>'product_id','product_code'=>'product_code','variant_id'=>'variant_id','product_batch_id'=>'product_batch_id','imei_number'=>'imei_number','unit'=>'sale_unit','quantity'=>'qty','net_unit_price'=>'net_unit_price','subtotal'=>'subtotal','discount'=>'discount'];
        foreach ($data['lines'] as $line) {
            foreach ($map as $from=>$to) $payload[$to][] = $line[$from];
            $payload['total_qty'] = bcadd($payload['total_qty'], $line['quantity'], 4);
        }
        $payload['paid_amount'] = $payload['paying_amount'] = $payload['paying_method'] = $payload['account_id'] = $payload['cheque_no'] = [];
        foreach ($data['payments'] as $payment) {
            $payload['paid_amount'][] = $payment['amount'];
            $payload['paying_amount'][] = $payment['amount'];
            $payload['paying_method'][] = $payment['method'];
            $payload['account_id'][] = $payment['account_id'];
            $payload['cheque_no'][] = $payment['cheque_no'];
        }
        if (!$data['payments']) {
            foreach (['paid_amount','paying_amount','paying_method','account_id','cheque_no'] as $key) unset($payload[$key]);
        }
        return $payload;
    }
}

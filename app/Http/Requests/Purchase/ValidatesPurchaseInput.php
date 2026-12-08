<?php

namespace App\Http\Requests\Purchase;

use App\Services\PurchaseLinePayload;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

trait ValidatesPurchaseInput
{
    protected function preparePurchaseInput(): void
    {
        try {
            $data = (new PurchaseLinePayload())->decode($this->except('document'));
            foreach (['order_tax_rate', 'order_discount', 'shipping_cost'] as $field) {
                if (!array_key_exists($field, $data)) {
                    throw new InvalidArgumentException('The purchase totals are incomplete. Reload the purchase; no purchase was saved.');
                }
                if ($data[$field] === '' || $data[$field] === null) $data[$field] = '0';
            }
            $this->merge($data);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['purchase_lines' => $e->getMessage()]);
        }
    }

    protected function purchaseInputRules(): array
    {
        $count = count((array) $this->input('product_id', []));
        $rules = [
            'status' => 'required|integer|in:1,2,3,4',
            'product_id' => 'required|array|min:1',
            'product_id.*' => 'required|integer|exists:products,id,is_active,1',
            'product_code.*' => 'required|string|max:191',
            'purchase_unit.*' => 'required|string|max:191',
            'qty.*' => 'required|numeric|decimal:0,6|min:0.000001|max:99999999999',
            'recieved.*' => 'required|numeric|decimal:0,6|min:0|max:99999999999',
            'net_unit_margin_type.*' => 'required|in:flat,percentage',
            'tax_rate.*' => 'required|numeric|min:0|max:100',
            'order_tax_rate' => 'required|numeric|min:0|max:100',
            'order_discount' => 'required|numeric|min:0|max:99999999999.9999',
            'shipping_cost' => 'required|numeric|min:0|max:99999999999.9999',
            'batch_no.*' => 'nullable|string|max:191',
            'expired_date.*' => 'nullable|date_format:Y-m-d',
            'imei_number.*' => 'nullable|string',
            'product_purchase_id.*' => 'nullable|integer|min:1',
        ];
        foreach (PurchaseLinePayload::REQUIRED as $field) {
            $rules[$field] = 'required|array|size:'.$count;
        }
        foreach (PurchaseLinePayload::OPTIONAL as $field) {
            $rules[$field] = 'array|size:'.$count;
        }
        foreach (['unit_cost', 'net_unit_cost', 'net_unit_price', 'discount', 'tax', 'subtotal'] as $field) {
            $rules[$field.'.*'] = 'required|numeric|min:0|max:99999999999.9999';
        }
        $rules['net_unit_margin.*'] = 'required|numeric|min:-99999999999.9999|max:99999999999.9999';
        foreach (['raw_unit_cost', 'unit_discount'] as $field) {
            $rules[$field.'.*'] = 'nullable|numeric|min:0|max:99999999999.9999';
        }
        return $rules;
    }

    protected function validateReceivedQuantities($validator): void
    {
        if ($validator->errors()->isNotEmpty()) return;
        foreach ((array) $this->input('qty', []) as $index => $quantity) {
            $received = (string) $this->input('recieved.'.$index);
            if (bccomp($received, (string) $quantity, 6) > 0) {
                $validator->errors()->add('recieved.'.$index, 'Received quantity cannot exceed the purchased quantity.');
            }
            if ((int) $this->input('status') === 1 && bccomp($received, (string) $quantity, 6) !== 0) {
                $validator->errors()->add('recieved.'.$index, 'A received purchase must receive the full purchased quantity.');
            }
            if (in_array((int) $this->input('status'), [3, 4], true) && bccomp($received, '0', 6) !== 0) {
                $validator->errors()->add('recieved.'.$index, 'Pending or ordered purchases cannot receive stock.');
            }
        }
    }
}

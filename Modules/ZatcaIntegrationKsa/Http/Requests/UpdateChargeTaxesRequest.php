<?php

namespace Modules\ZatcaIntegrationKsa\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateChargeTaxesRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->can('zatca.settings') ?? false; }

    public function rules(): array
    {
        return ['shipping_cost' => ['present', 'nullable', 'integer', 'min:1'],
            'service_charge' => ['present', 'nullable', 'integer', 'min:1'],
            'tax_mapping_confirmed' => ['accepted']];
    }
}

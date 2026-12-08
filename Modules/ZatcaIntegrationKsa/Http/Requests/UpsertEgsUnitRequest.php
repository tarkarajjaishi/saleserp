<?php

namespace Modules\ZatcaIntegrationKsa\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertEgsUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('zatca.settings') ?? false;
    }

    public function rules(): array
    {
        $egs = $this->route('egs');
        $egsId = $egs?->id;
        $environment = $this->input('environment');

        return [
            'warehouse_id' => [
                'required',
                'integer',
                'exists:warehouses,id',
                ...($egsId ? [Rule::in([$egs->warehouse_id])] : [Rule::unique('zatca_egs_units', 'warehouse_id')
                    ->where(fn ($query) => $query->where('environment', $environment))
                ]),
            ],
            'environment' => ['required', Rule::in(['sandbox', 'simulation', 'production'])],
            'invoice_types' => ['required', Rule::in(['1000', '0100', '1100'])],
            'egs_uuid' => [
                'required',
                'uuid',
                Rule::unique('zatca_egs_units', 'egs_uuid')->ignore($egsId),
            ],
            'solution_version' => ['required', 'string', 'max:30'],
            'organization_name' => ['required', 'string', 'max:255'],
            'organization_unit_name' => ['required', 'string', 'max:255'],
            'common_name' => ['required', 'string', 'max:255'],
            'vat_number' => ['required', 'regex:/^3[0-9]{14}$/'],
            'seller_name' => ['required', 'string', 'max:255'],
            'seller_name_ar' => ['nullable', 'string', 'max:255'],
            'crn' => ['required', 'regex:/^[0-9]{10}$/'],
            'business_category' => ['required', 'string', 'max:100'],
            'street' => ['required', 'string', 'max:255'],
            'building_number' => ['required', 'regex:/^[0-9]{4}$/'],
            'additional_number' => ['nullable', 'regex:/^[0-9]{4}$/'],
            'district' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'postal_code' => ['required', 'regex:/^[0-9]{5}$/'],
            'activation_at' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'warehouse_id.unique' => 'This warehouse already has an EGS for the selected environment. Edit that EGS or prepare the next environment.',
            'vat_number.regex' => 'The VAT number must contain 15 digits and start with 3.',
            'crn.regex' => 'The Commercial Registration Number must contain exactly 10 digits.',
            'building_number.regex' => 'The building number must contain exactly 4 digits.',
            'additional_number.regex' => 'The additional number must contain exactly 4 digits.',
            'postal_code.regex' => 'The postal code must contain exactly 5 digits.',
        ];
    }
}

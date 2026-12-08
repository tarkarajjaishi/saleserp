<?php

namespace Modules\ZatcaIntegrationKsa\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTaxCategoryRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->can('zatca.settings') ?? false; }

    public function rules(): array
    {
        return ['tax_id' => ['required', 'integer', 'min:1'], 'category' => ['required', 'in:S,Z,E,O'],
            'reason_code' => ['nullable', 'string', 'max:32'], 'reason_text' => ['nullable', 'string', 'max:500'],
            'tax_category_confirmed' => ['accepted']];
    }
}

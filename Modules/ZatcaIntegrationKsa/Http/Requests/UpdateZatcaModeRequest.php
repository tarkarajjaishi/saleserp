<?php

namespace Modules\ZatcaIntegrationKsa\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateZatcaModeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('zatca.settings') ?? false;
    }

    public function rules(): array
    {
        return [
            'zatca_mode' => ['required', Rule::in(['disabled', 'phase1', 'phase2'])],
        ];
    }
}

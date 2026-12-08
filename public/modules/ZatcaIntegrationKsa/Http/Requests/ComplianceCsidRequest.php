<?php

namespace Modules\ZatcaIntegrationKsa\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ComplianceCsidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('zatca.onboarding') ?? false;
    }

    public function rules(): array
    {
        return [
            'otp' => ['required', 'digits:6'],
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AlertRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');
        $req = $create ? 'required' : 'sometimes';

        return [
            // the sensor must belong to the SAME tenant
            'sensor_id' => $create
                ? ['required', 'integer', Rule::exists('sensors', 'id')->where('tenant_id', app(TenantContext::class)->id())]
                : ['prohibited'],
            'condition' => [$req, Rule::in(['>', '<'])],
            'threshold' => [$req, 'numeric', 'between:-1000,1000'],
            'duration_minutes' => [$req, 'integer', 'min:0', 'max:1440'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}

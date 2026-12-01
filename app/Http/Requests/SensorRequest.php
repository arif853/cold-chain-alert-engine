<?php

namespace App\Http\Requests;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SensorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorization is enforced by SensorPolicy in the controller
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');
        $req = $create ? 'required' : 'sometimes';

        return [
            'external_id' => $create
                ? ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/',
                    Rule::unique('sensors', 'external_id')->where('tenant_id', app(TenantContext::class)->id())]
                : ['prohibited'],
            'name' => [$req, 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'unit' => ['sometimes', 'string', 'max:16'],
            'offline_after_minutes' => ['sometimes', 'integer', 'min:1', 'max:10080'],
        ];
    }
}

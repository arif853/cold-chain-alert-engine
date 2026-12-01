<?php

namespace App\Http\Requests;

use App\Support\UnsafeWebhookUrl;
use App\Support\UrlGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WebhookEndpointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $req = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'url' => [$req, 'string', 'url', 'max:2048', function (string $attr, mixed $value, \Closure $fail) {
                try {
                    app(UrlGuard::class)->resolve($value);
                } catch (UnsafeWebhookUrl) {
                    $fail('The webhook URL is not allowed.'); // generic on purpose
                }
            }],
            'secret' => ['sometimes', 'string', 'min:16', 'max:255'],
            'events' => [$req, 'array', 'min:1'],
            'events.*' => ['string', Rule::in(config('coldchain.events'))],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}

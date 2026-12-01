<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreReadingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authenticated by the sensor-key middleware
    }

    public function rules(): array
    {
        return [
            'sensor_id' => ['required', 'string', 'max:100'],
            'value' => ['required', 'numeric', 'between:-1000,1000'],
            'timestamp' => ['required', 'string', 'date'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('timestamp')) {
                    return;
                }

                $limit = now()->addMinutes(config('coldchain.future_tolerance_minutes'));
                if (Carbon::parse($this->input('timestamp'))->gt($limit)) {
                    $validator->errors()->add('timestamp', 'The timestamp must not be more than 5 minutes in the future.');
                }
            },
        ];
    }
}

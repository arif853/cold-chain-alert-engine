<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $role = ['required', Rule::enum(Role::class)];

        if ($this->isMethod('POST')) {
            // Identical validation whether or not the e-mail already exists (no account enumeration).
            return [
                'email' => ['required', 'email', 'max:255'],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:12', 'max:255'],
                'role' => $role,
            ];
        }

        return ['role' => $role];
    }
}

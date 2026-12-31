<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class AccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => Str::lower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        $register = $this->routeIs('auth.register');
        $rules = [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:72'],
            'remember' => ['sometimes', 'boolean'],
        ];
        if ($register) {
            $rules['name'] = ['required', 'string', 'max:255'];
            $rules['email'][] = 'unique:users,email';
            $rules['department_id'] = ['nullable', 'integer', 'exists:departments,id'];
            $rules['password'][] = 'min:8';
            $rules['password'][] = 'confirmed';
            $rules['password'][] = function ($key, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password must be at most 72 bytes.');
                }
            };
        }
        return $rules;
    }
}

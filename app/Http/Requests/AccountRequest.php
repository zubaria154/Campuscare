<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->isMethod('post') ? !auth('web')->check() : $this->user()?->status === 'active';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        $unique = Rule::unique(User::class, 'email');
        $rules = ['name' => 'required|string|max:100', 'email' => ['required', 'email', 'max:254', $unique]];
        if ($this->isMethod('post')) {
            $rules['password'] = ['required', 'string', 'min:12', 'confirmed', function ($key, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password cannot exceed 72 bytes.');
                }
            }];
            $rules['password_confirmation'] = 'required|string';
        } else {
            $unique->ignore($this->user());
            $rules['phone'] = ['nullable', 'string', 'regex:/^[+0-9() .-]{6,25}$/'];
            if ($this->user()->role === 'student') {
                $rules['department_id'] = 'nullable|integer|exists:departments,id';
            }
            $rules['current_password'] = [
                Rule::requiredIf($this->email !== $this->user()->email), 'nullable', 'string', 'current_password:sanctum',
            ];
        }
        return $rules;
    }

    public function after(): array
    {
        return [function ($validator) {
            if (array_diff(array_keys($this->all()), array_keys($this->rules()))) {
                $validator->errors()->add('account', 'Unexpected account fields.');
            }
        }];
    }
}

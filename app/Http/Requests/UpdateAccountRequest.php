<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email') && is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        $changesEmail = $this->filled('email')
            && $this->email !== strtolower($this->user()->email);
        $requiresCurrentPassword = $changesEmail || $this->filled('password');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'not_regex:/[\r\n]/',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->user()->id),
            ],
            'current_password' => [
                Rule::requiredIf($requiresCurrentPassword),
                'nullable',
                'string',
                'current_password:sanctum',
            ],
            'password' => ['sometimes', 'required', 'confirmed', Password::min(8)],
        ];
    }
}

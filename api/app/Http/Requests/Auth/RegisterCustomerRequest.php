<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Foundation\Http\FormRequest;

class RegisterCustomerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:254',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (User::withTrashed()->whereRaw('LOWER(email) = ?', [strtolower((string) $value)])->exists()) {
                        $fail('This email is already linked to a Pikit account.');
                    }
                },
            ],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed', new StrongPassword],
        ];
    }
}

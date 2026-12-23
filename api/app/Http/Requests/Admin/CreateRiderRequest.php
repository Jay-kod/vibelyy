<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Enums\VehicleType;
use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateRiderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::ADMIN
            && $this->user()?->status === UserStatus::ACTIVE;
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
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed', new StrongPassword],
            'vehicle_type' => ['required', Rule::enum(VehicleType::class)],
            'guarantor_name' => ['required', 'string', 'max:255'],
            'guarantor_phone' => ['required', 'string', 'max:20'],
        ];
    }
}

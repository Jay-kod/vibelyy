<?php

namespace App\Http\Requests\Admin;

use App\Enums\KycSecurityCheck;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKycSecurityCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::ADMIN
            && $this->user()?->status === UserStatus::ACTIVE;
    }

    public function rules(): array
    {
        $checkKeys = array_map(
            static fn (KycSecurityCheck $check): string => $check->value,
            KycSecurityCheck::cases(),
        );

        return [
            'check_key' => ['required', Rule::in($checkKeys)],
            'result' => ['required', Rule::in(['passed', 'failed'])],
        ];
    }
}

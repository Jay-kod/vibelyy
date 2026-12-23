<?php

namespace App\Http\Requests\Account;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class SubmitKycRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::CUSTOMER;
    }

    public function rules(): array
    {
        return [
            'id_type' => ['required', 'in:nin,bvn'],
            'id_number' => ['required', 'digits:11'],
            'national_id' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'consent' => ['required', 'accepted'],
        ];
    }
}

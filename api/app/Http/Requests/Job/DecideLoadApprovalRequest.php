<?php

namespace App\Http\Requests\Job;

use Illuminate\Foundation\Http\FormRequest;

class DecideLoadApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:approve,reject'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}

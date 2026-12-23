<?php

namespace App\Http\Requests\Rider;

use Illuminate\Foundation\Http\FormRequest;

class VerifyJobLoadRequest extends FormRequest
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
            'verified_size_tier_id' => ['required', 'integer', 'exists:size_tiers,id'],
            'verified_weight_kg' => ['nullable', 'numeric', 'gt:0', 'max:9999.99'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}

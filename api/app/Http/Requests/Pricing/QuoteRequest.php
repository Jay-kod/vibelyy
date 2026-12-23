<?php

namespace App\Http\Requests\Pricing;

use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'depot_id' => ['required', 'integer', 'exists:depots,id,is_active,1'],
            'speed_tier_id' => ['required', 'integer', 'exists:speed_tiers,id'],
            'size_tier_id' => ['required', 'integer', 'exists:size_tiers,id'],
            'dropoff_lat' => ['required', 'numeric', 'between:-90,90'],
            'dropoff_lng' => ['required', 'numeric', 'between:-180,180'],
        ];
    }
}

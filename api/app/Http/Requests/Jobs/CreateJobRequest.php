<?php

namespace App\Http\Requests\Jobs;

use App\Models\Job;
use Illuminate\Foundation\Http\FormRequest;

class CreateJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', Job::class);
    }

    public function rules(): array
    {
        return [
            'draft_id' => ['sometimes', 'nullable', 'integer'],
            'depot_id' => ['required', 'integer', 'exists:depots,id,is_active,1'],
            'waybill_number' => ['required', 'string', 'max:50'],
            'goods_description' => ['required', 'string', 'max:1000'],
            'size_tier_id' => ['required', 'integer', 'exists:size_tiers,id'],
            'speed_tier_id' => ['required', 'integer', 'exists:speed_tiers,id'],
            'collector_name' => ['required', 'string', 'max:255'],
            'collector_phone' => ['required', 'string', 'max:20'],
            'collector_note' => ['nullable', 'string', 'max:500'],
            'dropoff_address' => ['nullable', 'string', 'max:255'],
            'dropoff_landmark' => ['required', 'string', 'max:255'],
            'dropoff_lat' => ['required', 'numeric', 'between:-90,90'],
            'dropoff_lng' => ['required', 'numeric', 'between:-180,180'],
            'dropoff_pin_confirmed' => ['required', 'accepted'],
            'pickup_ready_confirmed' => ['required', 'accepted'],
            'receiver_name' => ['required', 'string', 'max:255'],
            'receiver_phone' => ['required', 'string', 'max:20'],
            'quote_token' => ['required', 'string', 'max:10000'],
        ];
    }
}

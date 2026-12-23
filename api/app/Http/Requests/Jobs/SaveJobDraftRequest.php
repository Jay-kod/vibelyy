<?php

namespace App\Http\Requests\Jobs;

use Illuminate\Foundation\Http\FormRequest;

class SaveJobDraftRequest extends FormRequest
{
    private const DATA_FIELDS = [
        'depot_id',
        'waybill_number',
        'goods_description',
        'size_tier_id',
        'speed_tier_id',
        'collector_name',
        'collector_phone',
        'collector_note',
        'dropoff_address',
        'dropoff_landmark',
        'dropoff_lat',
        'dropoff_lng',
        'dropoff_pin_confirmed',
        'pickup_ready_confirmed',
        'receiver_name',
        'receiver_phone',
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'creation_key' => ['sometimes', 'nullable', 'uuid'],
            'data' => ['sometimes', 'array:'.implode(',', self::DATA_FIELDS)],
            'data.depot_id' => ['sometimes', 'nullable', 'integer'],
            'data.waybill_number' => ['sometimes', 'nullable', 'string', 'max:50'],
            'data.goods_description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'data.size_tier_id' => ['sometimes', 'nullable', 'integer'],
            'data.speed_tier_id' => ['sometimes', 'nullable', 'integer'],
            'data.collector_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'data.collector_phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'data.collector_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'data.dropoff_address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'data.dropoff_landmark' => ['sometimes', 'nullable', 'string', 'max:255'],
            'data.dropoff_lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'data.dropoff_lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'data.dropoff_pin_confirmed' => ['sometimes', 'boolean'],
            'data.pickup_ready_confirmed' => ['sometimes', 'boolean'],
            'data.receiver_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'data.receiver_phone' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isOwnerOrAdmin = $user && ($user->id === $this->customer_id || $user->role === UserRole::ADMIN);
        $isRiderOrAdmin = $user && ($user->id === $this->rider_id || $user->role === UserRole::ADMIN);

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status?->value ?? (string) $this->status,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ]),
            'rider_id' => $this->rider_id,
            'rider' => new UserResource($this->whenLoaded('rider')),
            'depot' => new DepotResource($this->whenLoaded('depot')),
            'speed_tier' => new SpeedTierResource($this->whenLoaded('speedTier')),
            'size_tier' => new SizeTierResource($this->whenLoaded('sizeTier')),
            'verified_size_tier' => new SizeTierResource($this->whenLoaded('verifiedSizeTier')),
            'load_verification' => $this->load_approval_status !== null ? [
                'verified_size_tier_id' => $this->verified_size_tier_id,
                'verified_weight_kg' => $this->verified_weight_kg !== null ? (float) $this->verified_weight_kg : null,
                'adjustment_kobo' => (int) $this->load_adjustment_kobo,
                'proposed_total_kobo' => $this->load_approval_status === 'pending'
                    ? max(0, (int) $this->total_kobo + (int) $this->load_adjustment_kobo)
                    : (int) $this->total_kobo,
                'approval_status' => $this->load_approval_status,
                'note' => $this->load_verification_note,
                'verified_at' => $this->load_verified_at?->toISOString(),
                'decided_at' => $this->load_approval_decided_at?->toISOString(),
            ] : null,
            'waybill_number' => $this->waybill_number,
            'goods_description' => $this->goods_description,
            'collector_name' => $this->collector_name,
            'collector_phone' => $this->collector_phone,
            'collector_note' => $this->collector_note,
            'dropoff_address' => $this->dropoff_address,
            'dropoff_landmark' => $this->dropoff_landmark,
            'dropoff_lat' => $this->dropoff_lat ? (float) $this->dropoff_lat : null,
            'dropoff_lng' => $this->dropoff_lng ? (float) $this->dropoff_lng : null,
            'dropoff_pin_confirmed_at' => $this->dropoff_pin_confirmed_at?->toISOString(),
            'pickup_ready_confirmed_at' => $this->pickup_ready_confirmed_at?->toISOString(),
            'receiver_name' => $this->receiver_name,
            'receiver_phone' => $this->receiver_phone,
            'distance_km' => (float) $this->distance_km,
            'subtotal_kobo' => (int) $this->subtotal_kobo,
            'total_kobo' => (int) $this->total_kobo,
            'rider_earning_kobo' => $this->when($isRiderOrAdmin, (int) $this->rider_earning_kobo),
            'pin_attempts' => (int) $this->pin_attempts,
            // PIN is only visible to the customer and admin
            'delivery_pin' => $this->when($isOwnerOrAdmin, $this->delivery_pin),
            'photos' => JobPhotoResource::collection($this->whenLoaded('photos')),
            'price_lines' => JobPriceLineResource::collection($this->whenLoaded('priceLines')),
            'status_history' => JobStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
            'delivered_at' => $this->delivered_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

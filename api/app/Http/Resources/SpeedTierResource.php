<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SpeedTierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'fee_kobo' => (int) $this->fee_kobo,
            'sla_minutes' => (int) $this->sla_minutes,
            'is_active' => (bool) $this->is_active,
        ];
    }
}

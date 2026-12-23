<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SizeTierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'fee_kobo' => (int) $this->fee_kobo,
            'description' => $this->description,
            'max_weight_kg' => $this->max_weight_kg === null ? null : (float) $this->max_weight_kg,
            'is_active' => (bool) $this->is_active,
        ];
    }
}

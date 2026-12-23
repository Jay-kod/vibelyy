<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobStatusHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'from_status' => $this->from_status?->value ?? (string) $this->from_status,
            'to_status' => $this->to_status?->value ?? (string) $this->to_status,
            'note' => $this->note,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobPriceLineResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type?->value ?? (string) $this->type,
            'label' => $this->label,
            'amount_kobo' => (int) $this->amount_kobo,
        ];
    }
}

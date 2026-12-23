<?php

namespace App\Http\Resources;

use App\Models\JobPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JobPhoto
 */
class JobPhotoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_id' => $this->job_id,
            'type' => $this->type->value,
            'url' => $this->getTemporaryUrl(),
            'taken_by' => $this->taken_by,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

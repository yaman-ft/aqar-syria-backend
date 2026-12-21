<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VerificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['id', 'user_id', 'organization_id', 'property_id', 'status', 'reason', 'reviewed_at', 'created_at']),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map->only(['id', 'mime', 'size'])),
        ];
    }
}

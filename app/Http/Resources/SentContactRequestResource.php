<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SentContactRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'listing_id', 'status', 'message', 'contact_method', 'consented_at', 'created_at', 'updated_at']);
    }
}

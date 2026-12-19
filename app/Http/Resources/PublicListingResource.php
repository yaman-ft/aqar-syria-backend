<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only([
                'id', 'property_id', 'title', 'slug', 'purpose', 'price', 'currency_id',
                'is_negotiable', 'rental_period', 'published_at', 'expires_at',
            ]),
            'property_type_id' => $this->property->property_type_id,
            'location_id' => $this->property->location_id,
            'total_area' => $this->property->total_area,
            'media' => $this->reviewedImages->map(fn ($image) => new ListingImageResource($image, $this->slug)),
            ...PublicPropertyResource::locationFields($this->property),
        ];
    }
}

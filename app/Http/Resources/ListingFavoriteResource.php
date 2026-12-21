<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingFavoriteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $listing = $this->publicListing;

        return [
            'id' => $this->id,
            'listing_id' => $this->listing_id,
            'saved_at' => $this->created_at,
            'available' => $listing?->property !== null,
            'listing' => $listing?->property === null ? null : new PublicListingResource($listing),
        ];
    }
}

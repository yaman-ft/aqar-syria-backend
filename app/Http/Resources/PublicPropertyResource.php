<?php

namespace App\Http\Resources;

use App\Enums\PropertyLocationVisibility;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicPropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $listing = $this->listings->first();

        return [
            'id' => $this->id,
            'price' => $listing->price,
            'currency_id' => $listing->currency_id,
            'area' => $this->total_area === null ? $this->area : (float) $this->total_area,
            'rooms' => $this->rooms,
            'type' => $listing->purpose,
            'status' => $listing->publication_status,
            'location_id' => $this->location_id,
            'updated_at' => $listing->updated_at,
            ...$this->when($request->route('id') !== null, fn () => [
                'age' => $this->age,
                'ai_estimated_price' => $this->ai_estimated_price,
            ], []),
            ...self::locationFields($this->resource),
        ];
    }

    public static function locationFields(Property $property): array
    {
        $center = $property->location_visibility === PropertyLocationVisibility::Approximate
            ? $property->trustedPublicCenter ?? $property->publicCenterDistrict?->trustedCityCenter
            : null;
        if ($center === null || ($property->private_latitude !== null
            && $center->public_center_latitude == $property->private_latitude
            && $center->public_center_longitude == $property->private_longitude)) {
            return [];
        }

        return [
            'public_latitude' => $center->public_center_latitude,
            'public_longitude' => $center->public_center_longitude,
        ];
    }
}

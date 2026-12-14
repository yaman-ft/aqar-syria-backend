<?php

namespace App\Http\Resources;

use App\Enums\PropertyLocationVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicPropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $center = $this->location_visibility === PropertyLocationVisibility::Approximate ? $this->address : null;
        $showCenter = $center !== null && ($this->private_latitude === null
            || $center->public_center_latitude != $this->private_latitude
            || $center->public_center_longitude != $this->private_longitude);

        return [
            'id' => $this->id,
            'price' => $this->price,
            'area' => $this->total_area === null ? $this->area : (float) $this->total_area,
            'rooms' => $this->rooms,
            'type' => $this->type,
            'status' => $this->status,
            'location_id' => $this->location_id,
            'updated_at' => $this->updated_at,
            ...$this->when($request->route('id') !== null, fn () => [
                'age' => $this->age,
                'ai_estimated_price' => $this->ai_estimated_price,
            ], []),
            ...$this->when($showCenter, fn () => [
                'public_latitude' => $center->public_center_latitude,
                'public_longitude' => $center->public_center_longitude,
            ], []),
        ];
    }
}

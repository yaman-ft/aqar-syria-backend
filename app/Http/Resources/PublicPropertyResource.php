<?php

namespace App\Http\Resources;

use App\Enums\PropertyLocationVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicPropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'price' => $this->price,
            'area' => $this->total_area === null ? $this->area : (float) $this->total_area,
            'rooms' => $this->rooms,
            'type' => $this->type,
            'status' => $this->status,
            'location_id' => $this->location_id,
            'updated_at' => $this->updated_at,
            ...$this->when($request->route('id') !== null, fn () => [
                'description' => $this->description,
                'age' => $this->age,
                'ai_estimated_price' => $this->ai_estimated_price,
            ], []),
            ...$this->when($this->location_visibility === PropertyLocationVisibility::Approximate, fn () => [
                'public_address' => $this->public_address,
                'public_latitude' => $this->public_latitude,
                'public_longitude' => $this->public_longitude,
            ], []),
        ];
    }
}

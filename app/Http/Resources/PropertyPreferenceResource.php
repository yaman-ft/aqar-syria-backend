<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PropertyPreferenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['id', 'name', 'purpose', 'property_type_id', 'currency_id', 'min_price', 'max_price', 'min_area', 'max_area', 'move_in_date', 'notes', 'is_active', 'is_default']),
            ...$this->resource->criteria(),
        ];
    }
}

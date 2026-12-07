<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class LocationResource extends ReferenceEntryResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'country_id' => $this->country_id,
            'parent_id' => $this->parent_id,
            'location_type' => $this->location_type->value,
            'requires_client_confirmation' => $this->requires_client_confirmation,
        ];
    }
}

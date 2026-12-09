<?php

namespace App\Http\Resources;

use App\Models\PropertyAttributeValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ManagedPropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_by' => $this->created_by,
            'owner_user_id' => $this->owner_user_id,
            'organization_id' => $this->organization_id,
            'property_type_id' => $this->property_type_id,
            'location_id' => $this->location_id,
            'total_area' => $this->total_area,
            'net_area' => $this->net_area,
            'private_address' => $this->private_address,
            'private_latitude' => $this->private_latitude,
            'private_longitude' => $this->private_longitude,
            'public_address' => $this->public_address,
            'public_latitude' => $this->public_latitude,
            'public_longitude' => $this->public_longitude,
            'location_visibility' => $this->location_visibility?->value,
            'availability_status' => $this->availability_status?->value,
            'attributes' => $this->attributeValues->map(fn (PropertyAttributeValue $value) => [
                'attribute_id' => $value->attribute_id,
                'data_type' => $value->data_type->value,
                'value' => $value->value(),
            ]),
            'amenity_ids' => $this->amenities->modelKeys(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

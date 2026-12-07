<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicOrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'organization_type' => $this->organization_type,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'verification_status' => $this->verification_status,
            'status' => $this->status,
        ];
    }
}

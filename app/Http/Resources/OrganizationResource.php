<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class OrganizationResource extends PublicOrganizationResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'description' => $this->description,
            'registration_number' => $this->registration_number,
            'license_number' => $this->license_number,
            'established_year' => $this->established_year,
            'logo_url' => $this->logo_url,
            'cover_image_url' => $this->cover_image_url,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'website_url' => $this->website_url,
            'social_links' => $this->social_links === null ? null : (object) $this->social_links,
            'location_id' => $this->location_id,
            'address' => $this->address,
            'working_hours' => $this->working_hours === null ? null : (object) $this->working_hours,
        ];
    }
}

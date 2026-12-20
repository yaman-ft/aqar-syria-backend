<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->resource->only(['country_id', 'residence_location_id', 'preferred_currency_id', 'preferred_contact_method', 'whatsapp_number']), 'bio' => $this->bio, 'avatar_path' => $this->avatar_path, 'preferred_language' => $this->preferred_language, 'onboarding_completed_at' => $this->onboarding_completed_at];
    }
}

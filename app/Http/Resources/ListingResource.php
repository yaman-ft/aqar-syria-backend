<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only([
            'id', 'property_id', 'organization_id', 'created_by', 'title', 'slug', 'description',
            'purpose', 'advertiser_relationship', 'price', 'currency_id', 'is_negotiable', 'rental_period',
            'security_deposit', 'payment_method', 'contact_phone', 'contact_whatsapp', 'publication_status',
            'submitted_at', 'approved_at', 'approved_by', 'published_at', 'expires_at', 'expired_at',
            'last_renewed_at', 'renewal_count', 'closed_at', 'closed_reason', 'created_at', 'updated_at',
        ]);
    }
}

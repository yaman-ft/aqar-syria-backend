<?php

namespace App\Http\Resources;

use App\Enums\InvitationStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizationInvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'email' => $this->email,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at,
            'delivery_confirmed_at' => $this->delivery_confirmed_at,
            'is_expired' => $this->status === InvitationStatus::Pending && ! $this->expires_at->isFuture(),
            'responded_at' => $this->responded_at,
        ];
    }
}

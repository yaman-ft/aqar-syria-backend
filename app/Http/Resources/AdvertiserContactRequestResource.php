<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AdvertiserContactRequestResource extends SentContactRequestResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'organization_id' => $this->organization_id,
            'shared_contact' => $this->whenLoaded('statusChanges', fn () => $this->shared_contact),
            'status_changes' => $this->whenLoaded('statusChanges', fn () => $this->statusChanges->map->only(['actor_id', 'from_status', 'to_status', 'created_at'])),
            'notes' => $this->whenLoaded('notes', fn () => $this->notes->map->only(['id', 'actor_id', 'body', 'created_at'])),
        ];
    }
}

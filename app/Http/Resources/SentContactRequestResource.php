<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SentContactRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['id', 'listing_id', 'status', 'message', 'contact_method', 'consented_at', 'created_at', 'updated_at']),
            'decision' => $this->decision,
            'approved_contact' => $this->when(
                $this->decision === 'approved' && $this->resource->relationLoaded('statusChanges')
                    && (int) $this->seeker_id === $request->user()?->id,
                fn () => ['channel' => 'whatsapp', 'url' => 'https://wa.me/'.$this->approved_whatsapp],
            ),
            'listing' => $this->whenLoaded('publicListing', fn () => $this->publicListing?->only(['slug', 'title'])),
            'status_changes' => $this->whenLoaded('statusChanges', fn () => $this->statusChanges
                ->map(fn ($change) => $change->only(['from_status', 'to_status', 'created_at']))),
        ];
    }
}

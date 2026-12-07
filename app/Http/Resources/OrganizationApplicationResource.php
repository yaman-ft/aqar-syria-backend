<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class OrganizationApplicationResource extends OrganizationResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'created_by' => $this->created_by,
            'application_submitted_at' => $this->application_submitted_at,
            'reviewed_at' => $this->reviewed_at,
            'rejection_reason' => $this->rejection_reason,
        ];
    }
}

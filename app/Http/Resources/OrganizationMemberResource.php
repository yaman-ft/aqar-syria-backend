<?php

namespace App\Http\Resources;

use App\Enums\AuthorizationRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizationMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn () => [
                'first_name' => $this->user->first_name,
                'last_name' => $this->user->last_name,
                'email' => $this->user->email,
            ]),
            'membership_status' => $this->membership_status,
            'job_title' => $this->job_title,
            'joined_at' => $this->joined_at,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->where('guard_name', AuthorizationRole::GUARD)
                ->pluck('name')->intersect(array_column(AuthorizationRole::membershipRoles(), 'value'))->sort()->values()),
        ];
    }
}

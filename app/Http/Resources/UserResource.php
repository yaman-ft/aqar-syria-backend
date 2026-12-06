<?php

namespace App\Http\Resources;

use App\Enums\AuthorizationRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'status' => $this->status,
            'email_verified_at' => $this->email_verified_at,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')
                ->map(fn (string $name) => AuthorizationRole::tryFrom($name)?->legacyApiName() ?? $name)
                ->unique()->values()),
            'authorization_roles' => $this->whenLoaded('roles', fn () => $this->roles
                ->where('guard_name', AuthorizationRole::GUARD)->pluck('name')
                ->intersect(array_column(AuthorizationRole::userRoles(), 'value'))->values()),
            'profile' => new UserProfileResource($this->whenLoaded('profile')),
        ];
    }
}

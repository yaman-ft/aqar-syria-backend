<?php

namespace App\Http\Resources;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\ContactRequest;
use App\Models\ListingFavorite;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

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
            'marketplace_capabilities' => $this->whenLoaded('roles', fn () => $this->capabilities()),
            'profile' => new UserProfileResource($this->whenLoaded('profile')),
        ];
    }

    private function capabilities(): array
    {
        $user = $this->resource;
        if (! $user->isActive() || ! $user->hasVerifiedEmail()
            || $user->hasRole(AuthorizationRole::WebsiteAdmin)) {
            return [];
        }

        return array_keys(array_filter([
            'seeker_workspace' => RoleAuthorization::allows(
                $user, AuthorizationPermission::ManageOwnPreferences, AuthorizationRole::PropertySeeker,
            ),
            'owner_workspace' => RoleAuthorization::allows(
                $user, AuthorizationPermission::UpdateOwnProperty, AuthorizationRole::PropertyOwner,
            ),
            'organization_workspace' => Organization::visibleTo($user)->exists(),
            'listing_favorites' => Gate::forUser($user)->allows('manage', ListingFavorite::class),
            'contact_requests' => Gate::forUser($user)->allows('seeker', ContactRequest::class),
        ]));
    }
}

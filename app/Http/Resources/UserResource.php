<?php

namespace App\Http\Resources;

use App\Authorization\RoleAuthorization;
use App\Enums\AccountCategory;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Enums\OrganizationStatus;
use App\Enums\RegistrationIntent;
use App\Models\ContactRequest;
use App\Models\ListingFavorite;
use App\Models\Organization;
use App\Models\OrganizationMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        $verified = $user->isActive() && $user->hasVerifiedEmail()
            && ! $user->hasRole(AuthorizationRole::WebsiteAdmin);
        $application = $verified ? Organization::whereBelongsTo($user, 'creator')
            ->whereNotNull('application_submitted_at')->latest('id')->first() : null;
        $memberships = $verified ? OrganizationMember::whereBelongsTo($user)
            ->where('membership_status', OrganizationMember::ACTIVE)
            ->whereHas('organization', fn ($query) => $query->visibleTo($user))
            ->with('roles')->orderBy('id')->get()->map(fn (OrganizationMember $membership) => [
                'id' => $membership->id,
                'organization_id' => $membership->organization_id,
                'roles' => $membership->roles->where('guard_name', AuthorizationRole::GUARD)->pluck('name')->values(),
            ])->all() : [];
        $capabilities = $verified ? $this->capabilities($memberships !== []) : [];
        $workspaces = array_values(array_intersect($capabilities, match ($user->accountCategory()) {
            AccountCategory::Seeker => ['seeker_workspace'],
            AccountCategory::Owner => ['owner_workspace'],
            AccountCategory::Company => ['company_onboarding', 'organization_workspace'],
            AccountCategory::Employee, AccountCategory::Developer => ['organization_workspace'],
            default => [],
        }));
        if ($verified && $user->registration_intent === RegistrationIntent::Company
            && ($application === null || in_array($application->status, [OrganizationStatus::Pending->value, OrganizationStatus::Rejected->value], true))) {
            $workspaces[] = 'company_onboarding';
        }

        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'status' => $this->status,
            'email_verified_at' => $this->email_verified_at,
            'registration_intent' => $this->registration_intent?->value,
            'account_category' => $user->accountCategory()?->value,
            'account_state' => $user->hasAccountConflict() ? 'legacy_conflict' : ($user->isActive() ? 'active' : 'inactive'),
            'organization_application' => $application === null ? null : [
                'id' => $application->id,
                'status' => $application->status,
                'rejection_reason' => $application->rejection_reason,
            ],
            'available_workspaces' => $workspaces,
            'organization_memberships' => $memberships,
            'account_capabilities' => [
                'manage_profile' => $user->isActive(),
                'submit_organization_application' => $verified && $user->accountCategory() === AccountCategory::Company && ! $user->hasAccountConflict(),
                'view_organization_applications' => $verified && $user->accountCategory() === AccountCategory::Company && ! $user->hasAccountConflict(),
                'manage_notifications' => $verified,
            ],
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')
                ->map(fn (string $name) => AuthorizationRole::tryFrom($name)?->legacyApiName() ?? $name)
                ->unique()->values()),
            'authorization_roles' => $this->whenLoaded('roles', fn () => $this->roles
                ->where('guard_name', AuthorizationRole::GUARD)->pluck('name')
                ->intersect(array_column(AuthorizationRole::userRoles(), 'value'))->values()),
            'marketplace_capabilities' => $this->whenLoaded('roles', $capabilities),
            'profile' => new UserProfileResource($this->whenLoaded('profile')),
        ];
    }

    private function capabilities(bool $hasOrganizationWorkspace): array
    {
        $user = $this->resource;

        return array_keys(array_filter([
            'seeker_workspace' => RoleAuthorization::allows(
                $user, AuthorizationPermission::ManageOwnPreferences, AuthorizationRole::PropertySeeker,
            ),
            'owner_workspace' => RoleAuthorization::allows(
                $user, AuthorizationPermission::UpdateOwnProperty, AuthorizationRole::PropertyOwner,
            ),
            'organization_workspace' => $hasOrganizationWorkspace,
            'listing_favorites' => Gate::forUser($user)->allows('manage', ListingFavorite::class),
            'contact_requests' => Gate::forUser($user)->allows('seeker', ContactRequest::class),
        ]));
    }
}

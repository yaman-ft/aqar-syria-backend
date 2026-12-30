<?php

namespace App\Policies;

use App\Authorization\AccountCompatibility;
use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrganizationPolicy
{
    public function view(User $user, Organization $organization): Response
    {
        return $this->allows($user, $organization, AuthorizationPermission::ViewOrganization, ...AuthorizationRole::membershipRoles());
    }

    public function update(User $user, Organization $organization): Response
    {
        return $this->allows($user, $organization, AuthorizationPermission::ManageOrganizationProfile, AuthorizationRole::CompanyAdmin);
    }

    public function manageMembers(User $user, Organization $organization): Response
    {
        return $this->allows($user, $organization, AuthorizationPermission::ManageOrganizationMembers, AuthorizationRole::CompanyAdmin);
    }

    public function manageMember(User $user, Organization $organization, OrganizationMember $target): Response
    {
        if ($target->organization_id !== $organization->getKey()) {
            return Response::denyAsNotFound();
        }

        return $this->manageMembers($user, $organization);
    }

    private function allows(User $user, Organization $organization, AuthorizationPermission $permission, AuthorizationRole ...$roles): Response
    {
        $membership = $this->activeMembership($user, $organization);

        if (! $membership) {
            return Response::denyAsNotFound();
        }

        return RoleAuthorization::allows($membership, $permission, ...$roles)
            ? Response::allow()
            : Response::deny();
    }

    private function activeMembership(User $user, Organization $organization): ?OrganizationMember
    {
        if (! AccountCompatibility::canUseOrganization($user)
            || ! $user->isActive() || ! $user->hasVerifiedEmail() || $organization->status !== Organization::ACTIVE) {
            return null;
        }

        return $organization->memberships()
            ->whereBelongsTo($user)
            ->where('membership_status', OrganizationMember::ACTIVE)
            ->first();
    }
}

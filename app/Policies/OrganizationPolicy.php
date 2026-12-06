<?php

namespace App\Policies;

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
        $membership = $this->activeMembership($user, $organization);

        if (! $membership) {
            return Response::denyAsNotFound();
        }

        return RoleAuthorization::allows($membership, AuthorizationPermission::ViewOrganization,
            AuthorizationRole::CompanyAdmin, AuthorizationRole::CompanyEmployee, AuthorizationRole::Developer)
            ? Response::allow()
            : Response::deny();
    }

    public function manageMembers(User $user, Organization $organization): Response
    {
        $membership = $this->activeMembership($user, $organization);

        if (! $membership) {
            return Response::denyAsNotFound();
        }

        return RoleAuthorization::allows($membership, AuthorizationPermission::ManageOrganizationMembers, AuthorizationRole::CompanyAdmin)
            ? Response::allow()
            : Response::deny();
    }

    public function manageMember(User $user, Organization $organization, OrganizationMember $target): Response
    {
        if ($target->organization_id !== $organization->getKey()) {
            return Response::denyAsNotFound();
        }

        return $this->manageMembers($user, $organization);
    }

    private function activeMembership(User $user, Organization $organization): ?OrganizationMember
    {
        if (! $user->isActive() || ! $user->hasVerifiedEmail() || $organization->status !== Organization::ACTIVE) {
            return null;
        }

        return $organization->memberships()
            ->whereBelongsTo($user)
            ->where('membership_status', OrganizationMember::ACTIVE)
            ->first();
    }
}

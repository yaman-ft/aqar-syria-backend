<?php

namespace App\Policies;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission as Permission;
use App\Enums\AuthorizationRole;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;

class TrustPolicy
{
    public function platform(User $user, Permission $permission): bool
    {
        return app(PlatformPolicy::class)->access($user)
            && RoleAuthorization::allows($user, $permission, AuthorizationRole::WebsiteAdmin);
    }

    public function organization(User $user, Organization $organization): bool
    {
        return $organization->status === Organization::ACTIVE
            && RoleAuthorization::whereAllows(OrganizationMember::query()->whereBelongsTo($user)
                ->where('organization_id', $organization->id)->where('membership_status', OrganizationMember::ACTIVE),
                Permission::ManageOrganizationProperties, AuthorizationRole::CompanyAdmin, AuthorizationRole::Developer)->exists();
    }
}

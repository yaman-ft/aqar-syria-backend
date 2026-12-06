<?php

namespace App\Authorization;

use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\OrganizationMember;
use App\Models\User;

class RoleAuthorization
{
    public static function allows(
        User|OrganizationMember $subject,
        AuthorizationPermission $permission,
        AuthorizationRole ...$roles,
    ): bool {
        $membershipScoped = $subject instanceof OrganizationMember;

        if ($permission->isOrganizationScoped() !== $membershipScoped) {
            return false;
        }

        $availableRoles = $membershipScoped ? AuthorizationRole::membershipRoles() : AuthorizationRole::userRoles();
        $roleNames = array_intersect(array_column($roles, 'value'), array_column($availableRoles, 'value'));

        return $subject->roles()
            ->whereIn('name', $roleNames)
            ->where('guard_name', AuthorizationRole::GUARD)
            ->whereHas('permissions', fn ($query) => $query
                ->where('name', $permission->value)
                ->where('guard_name', AuthorizationRole::GUARD))
            ->exists();
    }
}

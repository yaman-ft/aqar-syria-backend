<?php

namespace App\Authorization;

use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class RoleAuthorization
{
    public static function allows(
        User|OrganizationMember $subject,
        AuthorizationPermission $permission,
        AuthorizationRole ...$roles,
    ): bool {
        return self::whereAllows($subject->newQuery()->whereKey($subject->getKey()), $permission, ...$roles)->exists();
    }

    public static function whereAllows(
        Builder $subjects,
        AuthorizationPermission $permission,
        AuthorizationRole ...$roles,
    ): Builder {
        $membershipScoped = $subjects->getModel() instanceof OrganizationMember;

        if ($permission->isOrganizationScoped() !== $membershipScoped) {
            return $subjects->whereRaw('1 = 0');
        }

        $availableRoles = $membershipScoped ? AuthorizationRole::membershipRoles() : AuthorizationRole::userRoles();
        $roleNames = array_intersect(array_column($roles, 'value'), array_column($availableRoles, 'value'));

        return $subjects->whereHas('roles', fn (Builder $query) => $query
            ->whereIn('name', $roleNames)
            ->where('guard_name', AuthorizationRole::GUARD)
            ->whereHas('permissions', fn (Builder $permissions) => $permissions
                ->where('name', $permission->value)
                ->where('guard_name', AuthorizationRole::GUARD)));
    }
}

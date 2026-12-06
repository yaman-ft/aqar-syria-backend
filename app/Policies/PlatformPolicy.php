<?php

namespace App\Policies;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\User;

class PlatformPolicy
{
    public function access(User $user): bool
    {
        return $user->isActive() && $user->hasVerifiedEmail()
            && RoleAuthorization::allows($user, AuthorizationPermission::AccessPlatformAdmin, AuthorizationRole::WebsiteAdmin);
    }
}

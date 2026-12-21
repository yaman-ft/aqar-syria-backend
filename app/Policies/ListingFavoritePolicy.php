<?php

namespace App\Policies;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\User;

class ListingFavoritePolicy
{
    public function manage(User $user): bool
    {
        return $user->isActive() && $user->hasVerifiedEmail()
            && RoleAuthorization::allows($user, AuthorizationPermission::ManageOwnFavorites, AuthorizationRole::PropertySeeker);
    }
}

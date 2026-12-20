<?php

namespace App\Policies;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\PropertyPreference;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PropertyPreferencePolicy
{
    public function manage(User $user, ?PropertyPreference $preference = null): Response
    {
        if ($preference && (int) $preference->user_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $user->isActive() && $user->hasVerifiedEmail()
            && RoleAuthorization::allows($user, AuthorizationPermission::ManageOwnPreferences, AuthorizationRole::PropertySeeker)
            ? Response::allow() : Response::deny();
    }
}

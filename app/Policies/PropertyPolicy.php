<?php

namespace App\Policies;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PropertyPolicy
{
    public function update(User $user, Property $property): Response
    {
        if ($property->company_id !== null || $property->owner_id !== $user->uuid) {
            return Response::denyAsNotFound();
        }

        return $user->isActive() && $user->hasVerifiedEmail()
            && RoleAuthorization::allows($user, AuthorizationPermission::UpdateOwnProperty, AuthorizationRole::PropertyOwner)
            ? Response::allow()
            : Response::deny();
    }
}

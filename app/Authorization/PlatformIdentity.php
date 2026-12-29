<?php

namespace App\Authorization;

use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PlatformIdentity
{
    public static function marketplaceAffiliation(Builder $users): Builder
    {
        return $users->where(fn (Builder $query) => $query
            ->whereNotNull('users.registration_intent')
            ->orWhereHas('roles', fn (Builder $roles) => $roles
                ->where('guard_name', AuthorizationRole::GUARD)
                ->whereIn('name', [AuthorizationRole::PropertySeeker->value, AuthorizationRole::PropertyOwner->value]))
            ->orWhereIn('users.id', OrganizationMember::query()->select('user_id')));
    }

    public static function eligiblePanelUsers(): Builder
    {
        return RoleAuthorization::whereAllows(
            RoleAuthorization::whereAllows(
                User::query()->where('status', User::ACTIVE)->whereNotNull('email_verified_at'),
                AuthorizationPermission::AccessPlatformAdmin,
                AuthorizationRole::WebsiteAdmin,
            ),
            AuthorizationPermission::AccessAdminPanel,
            AuthorizationRole::WebsiteAdmin,
        );
    }

    public static function invalidateSessions(User $user): void
    {
        $user->forceFill(['remember_token' => null])->save();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->getKey())->delete();
        }
    }
}

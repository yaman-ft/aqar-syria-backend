<?php

namespace App\Authorization;

use App\Enums\AccountCategory;
use App\Enums\AuthorizationRole;
use App\Models\User;

final class AccountCompatibility
{
    public static function canApplyForOrganization(User $user): bool
    {
        return $user->accountCategory() === AccountCategory::Company && ! $user->hasAccountConflict();
    }

    public static function canUseOrganization(User $user): bool
    {
        return in_array($user->accountCategory(), [AccountCategory::Company, AccountCategory::Employee, AccountCategory::Developer], true)
            && ! $user->hasAccountConflict();
    }

    public static function canCreatePersonalResources(User $user): bool
    {
        return in_array($user->accountCategory(), [AccountCategory::Owner], true);
    }

    public static function invitationEligible(User $user): bool
    {
        return $user->isActive()
            && $user->accountCategory() === AccountCategory::Employee
            && ! $user->hasAccountConflict()
            && ! $user->hasRole(AuthorizationRole::PropertySeeker->value, AuthorizationRole::GUARD)
            && ! $user->hasRole(AuthorizationRole::PropertyOwner->value, AuthorizationRole::GUARD)
            && ! $user->hasRole(AuthorizationRole::WebsiteAdmin->value, AuthorizationRole::GUARD);
    }
}

<?php

namespace App\Enums;

enum AuthorizationPermission: string
{
    case ManageOwnPreferences = 'marketplace.preferences.manage-own';
    case UpdateOwnProperty = 'marketplace.properties.update-own';
    case ViewOrganization = 'organization.profile.view';
    case ManageOrganizationProfile = 'organization.profile.manage';
    case ManageOrganizationMembers = 'organization.members.manage';
    case ManageOrganizationProperties = 'organization.properties.manage';
    case UpdateAssignedProperty = 'organization.properties.update-assigned';
    case AccessPlatformAdmin = 'platform.admin.access';

    public function isOrganizationScoped(): bool
    {
        return match ($this) {
            self::ViewOrganization, self::ManageOrganizationProfile, self::ManageOrganizationMembers,
            self::ManageOrganizationProperties, self::UpdateAssignedProperty => true,
            default => false,
        };
    }
}

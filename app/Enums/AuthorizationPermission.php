<?php

namespace App\Enums;

enum AuthorizationPermission: string
{
    case ManageOwnFavorites = 'marketplace.favorites.manage-own';
    case SendContactRequests = 'marketplace.contact-requests.send';
    case ManageAssignedContactRequests = 'organization.contact-requests.manage-assigned';
    case ManageOwnPreferences = 'marketplace.preferences.manage-own';
    case UpdateOwnProperty = 'marketplace.properties.update-own';
    case ViewOrganization = 'organization.profile.view';
    case ManageOrganizationProfile = 'organization.profile.manage';
    case ManageOrganizationMembers = 'organization.members.manage';
    case ManageOrganizationProperties = 'organization.properties.manage';
    case UpdateAssignedProperty = 'organization.properties.update-assigned';
    case UpdateAssignedPropertyAvailability = 'organization.properties.update-assigned-availability';
    case ManageAssignedPropertyMedia = 'organization.properties.manage-assigned-media';
    case ReviewVerifications = 'platform.verifications.review';
    case ReviewListingReports = 'platform.reports.review';
    case ViewTrustAudit = 'platform.audit.view';
    case AccessAdminPanel = 'platform.panel.access';
    case ManagePlatformAccounts = 'platform.accounts.manage';
    case ViewPlatformProperties = 'platform.properties.view';
    case ViewPlatformSystem = 'platform.system.view';
    case ManageReferenceCatalog = 'platform.reference.manage';
    case AccessPlatformAdmin = 'platform.admin.access';

    public function isOrganizationScoped(): bool
    {
        return match ($this) {
            self::ViewOrganization, self::ManageOrganizationProfile, self::ManageOrganizationMembers,
            self::ManageOrganizationProperties, self::UpdateAssignedProperty, self::UpdateAssignedPropertyAvailability,
            self::ManageAssignedPropertyMedia, self::ManageAssignedContactRequests => true,
            default => false,
        };
    }
}

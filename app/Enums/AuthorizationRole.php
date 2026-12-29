<?php

namespace App\Enums;

enum AuthorizationRole: string
{
    case PropertySeeker = 'property_seeker';
    case PropertyOwner = 'property_owner';
    case CompanyAdmin = 'company_admin';
    case CompanyEmployee = 'company_employee';
    case Developer = 'developer';
    case WebsiteAdmin = 'website_admin';

    public const GUARD = 'web';

    public static function userRoles(): array
    {
        return [self::PropertySeeker, self::PropertyOwner, self::WebsiteAdmin];
    }

    public static function membershipRoles(): array
    {
        return [...self::managedMembershipRoles(), self::Developer];
    }

    public static function managedMembershipRoles(): array
    {
        return [self::CompanyAdmin, self::CompanyEmployee];
    }

    public function legacyApiName(): string
    {
        return match ($this) {
            self::PropertySeeker => 'seeker',
            self::PropertyOwner => 'owner',
            default => $this->value,
        };
    }
}

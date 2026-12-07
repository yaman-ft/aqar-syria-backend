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

    public static function registrationMap(): array
    {
        return ['seeker' => self::PropertySeeker, 'owner' => self::PropertyOwner];
    }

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
        return array_search($this, self::registrationMap(), true) ?: $this->value;
    }
}

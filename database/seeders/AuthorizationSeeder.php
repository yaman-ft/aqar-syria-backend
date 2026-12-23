<?php

namespace Database\Seeders;

use App\Enums\AuthorizationPermission as PermissionName;
use App\Enums\AuthorizationRole as RoleName;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AuthorizationSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            foreach (PermissionName::cases() as $permission) {
                Permission::findOrCreate($permission->value, RoleName::GUARD);
            }

            foreach (RoleName::cases() as $role) {
                $permissions = match ($role) {
                    RoleName::PropertySeeker => [PermissionName::ManageOwnPreferences, PermissionName::ManageOwnFavorites, PermissionName::SendContactRequests],
                    RoleName::PropertyOwner => [PermissionName::UpdateOwnProperty],
                    RoleName::CompanyAdmin => [
                        PermissionName::ViewOrganization,
                        PermissionName::ManageOrganizationProfile,
                        PermissionName::ManageOrganizationMembers,
                        PermissionName::ManageOrganizationProperties,
                    ],
                    RoleName::CompanyEmployee => [PermissionName::ViewOrganization, PermissionName::UpdateAssignedProperty],
                    RoleName::Developer => [PermissionName::ViewOrganization, PermissionName::ManageOrganizationProperties],
                    RoleName::WebsiteAdmin => [PermissionName::AccessPlatformAdmin, PermissionName::ReviewVerifications, PermissionName::ReviewListingReports, PermissionName::ViewTrustAudit,
                        PermissionName::AccessAdminPanel, PermissionName::ManagePlatformAccounts, PermissionName::ViewPlatformProperties,
                        PermissionName::ViewPlatformSystem, PermissionName::ManageReferenceCatalog],
                };

                Role::findOrCreate($role->value, RoleName::GUARD)
                    ->syncPermissions(array_column($permissions, 'value'));
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

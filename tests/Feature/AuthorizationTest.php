<?php

namespace Tests\Feature;

use App\Enums\AuthorizationPermission as PermissionName;
use App\Enums\AuthorizationRole as RoleName;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AuthorizationSeeder::class);
        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Origin', 'http://localhost:4200');

        Route::prefix('api/test-authorization')->middleware(['api', 'marketplace.auth'])->group(function (): void {
            Route::get('/organizations/{organization}', function (Organization $organization) {
                Gate::authorize('view', $organization);

                return response()->noContent();
            });
            Route::get('/organizations/{organization}/members/{member}', function (Organization $organization, OrganizationMember $member) {
                Gate::authorize('manageMember', [$organization, $member]);

                return response()->noContent();
            });
        });
    }

    public function test_website_administrator_session_cannot_use_marketplace_routes(): void
    {
        $admin = User::factory()->create()->assignRole(RoleName::WebsiteAdmin);

        $this->actingAs($admin, 'web')->getJson('/api/v1/me/preferences')->assertForbidden();
    }

    public function test_seeding_twice_reconciles_canonical_permissions_and_preserves_multiple_roles(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleName::PropertySeeker, RoleName::PropertyOwner);
        Role::findOrCreate('historical_role', 'web');
        Role::findByName('property_owner', 'web')->givePermissionTo(PermissionName::AccessPlatformAdmin);

        $this->seed(AuthorizationSeeder::class);

        $this->assertDatabaseCount('permission_roles', 7);
        $this->assertDatabaseCount('permissions', count(PermissionName::cases()));
        $this->assertDatabaseMissing('permission_roles', ['name' => 'guest']);
        $this->assertSame(['marketplace.properties.update-own'], Role::findByName('property_owner', 'web')->permissions()->pluck('name')->all());

        $roles = $this->actingAs($user, 'web')->getJson('/api/v1/me')->assertOk()->json('data.authorization_roles');
        $this->assertEqualsCanonicalizing(['property_seeker', 'property_owner'], $roles);
    }

    public function test_backfill_copies_only_safe_legacy_spatie_assignments(): void
    {
        $legacy = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['role' => 'normal_user']);
        Role::findByName('property_owner', 'web')->delete();
        $owner->assignRole(Role::findOrCreate('owner', 'web'));
        $legacy->assignRole(Role::findOrCreate('admin', 'web'));

        $migration = require database_path('migrations/2026_12_05_000001_backfill_canonical_registration_roles.php');
        $migration->up();
        $migration->up();

        $this->assertTrue($owner->fresh()->hasAllRoles(['owner', 'property_owner'], 'web'));
        $this->assertFalse($owner->fresh()->hasRole(RoleName::PropertySeeker));
        $this->assertFalse($legacy->fresh()->hasRole(RoleName::WebsiteAdmin));
        $this->assertFalse(Gate::forUser($legacy->fresh())->allows('access-platform-admin'));
        $this->assertDatabaseHas('roles', ['name' => 'admin']);
        $this->assertDatabaseHas('users', ['id' => $owner->id, 'uuid' => $owner->uuid, 'role' => 'normal_user']);
        $this->actingAs($owner->fresh(), 'web')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.roles', ['owner'])->assertJsonPath('data.authorization_roles', ['property_owner']);
    }

    public function test_admin_command_requires_an_exact_account_and_keeps_other_roles(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $user->assignRole(RoleName::PropertyOwner);
        $user->givePermissionTo(PermissionName::AccessPlatformAdmin);
        $this->assertFalse(Gate::forUser($user)->allows('access-platform-admin'));

        $command = 'authorization:grant-website-admin';
        $this->artisan($command, ['user' => $user->id, '--confirm-email' => 'wrong@example.test'])->assertFailed();
        $this->artisan($command, ['user' => $user->id])->assertFailed();

        $this->artisan($command, ['user' => $user->id, '--confirm-email' => $user->email])->assertFailed();
        $this->assertTrue($user->fresh()->hasRole(RoleName::PropertyOwner));
        $this->assertFalse($user->fresh()->hasRole(RoleName::WebsiteAdmin));
        $this->assertFalse(Gate::forUser($user)->allows(PermissionName::AccessPlatformAdmin->value));

        $admin = User::factory()->create();
        $args = ['user' => $admin->id, '--confirm-email' => $admin->email];
        $this->artisan($command, $args)->assertSuccessful();
        $this->artisan($command, $args)->assertSuccessful();
        $this->assertTrue(Gate::forUser($admin->fresh())->allows('access-platform-admin'));

        $admin->forceFill(['status' => 'suspended'])->save();
        $this->assertFalse(Gate::forUser($admin)->allows('access-platform-admin'));
    }

    #[TestWith(['unverified'])]
    #[TestWith(['suspended'])]
    #[TestWith(['deleted'])]
    public function test_cli_refuses_ineligible_admin_accounts(string $state): void
    {
        $user = User::factory()->create([
            'email_verified_at' => $state === 'unverified' ? null : now(),
            'status' => $state === 'suspended' ? 'suspended' : 'active',
        ]);
        if ($state === 'deleted') {
            $user->delete();
        }

        $this->artisan('authorization:grant-website-admin', ['user' => $user->id, '--confirm-email' => $user->email])->assertFailed();
        $this->assertFalse($user->hasRole(RoleName::WebsiteAdmin));
    }

    public function test_guest_global_roles_and_inactive_memberships_cannot_access_an_organization(): void
    {
        $user = User::factory()->create();
        $organization = $this->organization('first', $user);
        $path = "/api/test-authorization/organizations/{$organization->id}";

        $this->getJson($path)->assertUnauthorized();
        $user->assignRole(RoleName::CompanyAdmin, RoleName::Developer);
        $user->givePermissionTo(PermissionName::ViewOrganization);
        $this->actingAs($user, 'web')->getJson($path)->assertNotFound();

        $membership = $this->membership($organization, $user, RoleName::CompanyAdmin, 'suspended');
        $this->getJson($path)->assertNotFound();

        $membership->forceFill(['membership_status' => 'active'])->save();
        $this->getJson($path)->assertNoContent();

        $organization->forceFill(['status' => 'pending'])->save();
        $this->getJson($path)->assertNotFound();
    }

    public function test_company_admin_is_scoped_to_its_membership_and_nested_ids_are_concealed(): void
    {
        $user = User::factory()->create();
        $first = $this->organization('first', $user);
        $second = $this->organization('second', $user);
        $firstMember = $this->membership($first, $user, RoleName::CompanyAdmin);
        $secondMember = $this->membership($second, $user, RoleName::CompanyEmployee);
        $secondMember->givePermissionTo(PermissionName::ManageOrganizationMembers);

        $this->actingAs($user, 'web');
        $this->getJson("/api/test-authorization/organizations/{$first->id}/members/{$firstMember->id}")->assertNoContent();
        $this->getJson("/api/test-authorization/organizations/{$first->id}/members/{$secondMember->id}")->assertNotFound();
        $this->getJson("/api/test-authorization/organizations/{$second->id}")->assertNoContent();
        $this->getJson("/api/test-authorization/organizations/{$second->id}/members/{$secondMember->id}")->assertForbidden();
    }

    public function test_property_update_requires_owner_permission_and_personal_record_ownership(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $property = Property::factory()->for($owner, 'owner')->create(['company_id' => null]);

        $this->assertFalse(Gate::forUser($owner)->allows('update', $property));
        $owner->assignRole(RoleName::PropertyOwner, RoleName::PropertySeeker);
        $other->assignRole(RoleName::PropertyOwner);
        $this->assertTrue(Gate::forUser($owner)->allows('update', $property));
        $this->assertSame(404, Gate::forUser($other)->inspect('update', $property)->status());

        $property->company_id = 'company-owned';
        $this->assertSame(404, Gate::forUser($owner)->inspect('update', $property)->status());
    }

    private function organization(string $slug, User $creator): Organization
    {
        return Organization::create([
            'created_by' => $creator->id, 'organization_type' => 'company', 'name_ar' => $slug,
            'slug' => $slug, 'status' => 'active',
        ]);
    }

    private function membership(Organization $organization, User $user, RoleName $role, string $status = 'active'): OrganizationMember
    {
        $membership = $organization->memberships()->forceCreate([
            'user_id' => $user->id, 'membership_status' => $status,
        ]);
        $membership->assignRole($role);

        return $membership;
    }
}

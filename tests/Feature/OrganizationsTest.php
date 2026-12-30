<?php

namespace Tests\Feature;

use App\Enums\AuthorizationRole;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrganizationsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Origin', 'http://localhost:4200');
    }

    public function test_application_is_private_and_approval_grants_only_membership_privileges(): void
    {
        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        $applicant = User::factory()->create(['registration_intent' => 'company', 'account_category' => 'company']);
        $reviewer = User::factory()->create();
        $reviewer->assignRole(AuthorizationRole::WebsiteAdmin);
        $locationId = Location::where('code', 'sy-damascus-city')->sole()->id;

        $payload = [
            'organization_type' => 'agency',
            'name_ar' => 'مكتب عقاري',
            'name_en' => 'Example Realty',
            'registration_number' => 'REG-1',
            'license_number' => 'LIC-1',
            'established_year' => 2000,
            'logo_url' => 'https://example.test/logo.png',
            'cover_image_url' => 'https://example.test/cover.png',
            'email' => 'office@example.test',
            'phone' => '+963 0000',
            'whatsapp' => '+963 1111',
            'website_url' => 'https://example.test',
            'social_links' => ['instagram' => 'https://example.test/social'],
            'location_id' => strtoupper($locationId),
            'address' => 'Example office address',
            'working_hours' => ['monday' => ['opens_at' => '09:00', 'closes_at' => '17:00'], 'sunday' => null],
        ];

        $this->postJson('/api/v1/organizations', $payload)->assertUnauthorized();
        $this->actingAs($applicant, 'web')->postJson('/api/v1/organizations', [
            ...$payload, 'status' => 'active', 'verification_status' => 'verified', 'role' => 'company_admin',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status', 'verification_status', 'role']);

        $id = $this->postJson('/api/v1/organizations', $payload)->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.location_id', $locationId)->assertJsonPath('data.working_hours.monday.opens_at', '09:00')
            ->assertJsonPath('data.license_number', 'LIC-1')->json('data.id');
        $this->getJson('/api/v1/organization-applications')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/v1/organizations/{$id}")->assertNotFound();
        $this->postJson("/api/v1/admin/organization-applications/{$id}/decision", ['decision' => 'approve'])->assertForbidden();
        $this->assertDatabaseCount('organization_members', 0);

        $this->actingAsPanel($reviewer)->getJson('/api/v1/organization-applications')->assertForbidden();
        $this->getJson('/api/v1/admin/organization-applications')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson("/api/v1/admin/organization-applications/{$id}/decision", ['decision' => 'approve'])->assertOk()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.verification_status', 'unverified');
        $this->postJson("/api/v1/admin/organization-applications/{$id}/decision", ['decision' => 'approve'])->assertConflict();
        $this->assertDatabaseCount('organization_members', 1);
        $this->assertFalse($applicant->fresh()->hasRole(AuthorizationRole::CompanyAdmin));
        $this->getJson("/api/v1/organizations/{$id}")->assertForbidden();

        $this->actingAs($applicant, 'web')->getJson('/api/v1/me')->assertOk()
            ->assertJsonFragment(['marketplace_capabilities' => ['organization_workspace']]);
        $this->getJson("/api/v1/organizations/{$id}")->assertOk()
            ->assertJsonPath('data.name_en', 'Example Realty')->assertJsonMissingPath('data.reviewed_by');
    }

    public function test_developer_founder_cannot_approve_their_own_application(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $founder = User::factory()->create(['registration_intent' => 'company', 'account_category' => 'company']);
        $reviewer = User::factory()->create();
        $reviewer->assignRole(AuthorizationRole::WebsiteAdmin);

        $id = $this->actingAs($founder, 'web')->postJson('/api/v1/organizations', [
            'name_ar' => 'شركة تطوير', 'name_en' => 'Development Co', 'organization_type' => 'developer',
        ])->assertCreated()->json('data.id');

        $founder->assignRole(AuthorizationRole::WebsiteAdmin);
        $this->actingAsPanel($founder)->postJson("/api/v1/admin/organization-applications/{$id}/decision", ['decision' => 'approve'])->assertForbidden();
        $this->assertDatabaseCount('organization_members', 0);
        $this->actingAsPanel($reviewer)->postJson("/api/v1/admin/organization-applications/{$id}/decision", [
            'decision' => 'approve',
        ])->assertConflict();
        $founder->removeRole(AuthorizationRole::WebsiteAdmin);
        $this->postJson("/api/v1/admin/organization-applications/{$id}/decision", [
            'decision' => 'approve',
        ])->assertOk()->assertJsonPath('data.organization_type', 'developer');

        $this->assertTrue(OrganizationMember::sole()->hasAllRoles([AuthorizationRole::CompanyAdmin, AuthorizationRole::Developer]));
        $this->assertFalse($founder->fresh()->hasRole(AuthorizationRole::Developer));
    }

    public function test_rejected_application_has_no_members_and_legacy_pending_record_is_not_reviewable(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $applicant = User::factory()->create(['registration_intent' => 'company', 'account_category' => 'company']);
        $reviewer = User::factory()->create();
        $reviewer->assignRole(AuthorizationRole::WebsiteAdmin);
        $legacy = Organization::create([
            'created_by' => $applicant->id, 'name_ar' => 'Legacy', 'organization_type' => 'company', 'slug' => 'legacy',
            'status' => 'pending',
        ]);

        $id = $this->actingAs($applicant, 'web')->postJson('/api/v1/organizations', [
            'name_ar' => 'مكتب', 'name_en' => 'Agency', 'organization_type' => 'agency',
        ])->assertCreated()->json('data.id');
        $this->actingAsPanel($reviewer)->postJson("/api/v1/admin/organization-applications/{$legacy->id}/decision", [
            'decision' => 'approve',
        ])->assertNotFound();
        $this->postJson("/api/v1/admin/organization-applications/{$id}/decision", ['decision' => 'reject'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/organization-applications/{$id}/decision", [
            'decision' => 'reject', 'reason' => 'Registration evidence is incomplete.',
        ])->assertOk()->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Registration evidence is incomplete.');
        $this->assertDatabaseCount('organization_members', 0);
    }

    public function test_profile_edit_requires_a_scoped_admin_and_valid_profile_data(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create();
        $employee = User::factory()->create();
        $organization = $this->activeOrganization($admin, 'agency');
        $organization->update(['license_number' => 'PRIVATE-LICENSE', 'email' => 'private@example.test', 'address' => 'Private office address']);
        $this->membership($organization, $employee, AuthorizationRole::CompanyEmployee);
        $path = "/api/v1/organizations/{$organization->id}";

        $this->actingAs($employee, 'web')->getJson($path)->assertOk()
            ->assertJsonMissingPath('data.license_number')->assertJsonMissingPath('data.email')->assertJsonMissingPath('data.address');
        $this->getJson('/api/v1/organizations')->assertOk()->assertJsonMissingPath('data.0.license_number');
        $this->postJson($path.'/switch')->assertOk()->assertJsonMissingPath('data.organization.license_number');
        $this->patchJson($path, ['name_en' => 'Updated'])->assertForbidden();
        $this->actingAs($admin, 'web')->patchJson($path, [
            'logo_url' => 'javascript:example',
            'working_hours' => ['monday' => ['opens_at' => '16:00', 'closes_at' => '08:00']],
        ])->assertUnprocessable()->assertJsonValidationErrors('logo_url');
        $this->patchJson($path, ['working_hours' => ['monday' => ['opens_at' => '16:00', 'closes_at' => '08:00']]])
            ->assertUnprocessable()->assertJsonValidationErrors('working_hours.monday.closes_at');
        $this->patchJson($path, ['license_number' => 'NEW', 'organization_type' => 'developer'])
            ->assertUnprocessable()->assertJsonValidationErrors(['license_number', 'organization_type']);
        $this->patchJson($path, ['name_en' => 'Updated', 'description' => 'Office profile', 'status' => null])
            ->assertOk()->assertJsonPath('data.name_en', 'Updated')->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.license_number', 'PRIVATE-LICENSE');
    }

    public function test_context_switch_rechecks_membership_and_never_grants_cross_tenant_access(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create();
        $otherAdmin = User::factory()->create();
        $first = $this->activeOrganization($admin, 'first');
        $second = $this->activeOrganization($otherAdmin, 'second');
        $secondMembership = $this->membership($second, $admin, AuthorizationRole::CompanyEmployee);
        $other = $this->activeOrganization($otherAdmin, 'other');

        $this->actingAs($admin, 'web')->getJson('/api/v1/organizations')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson("/api/v1/organizations/{$first->id}/switch")->assertOk()
            ->assertJsonPath('data.membership.roles', ['company_admin']);
        $this->postJson("/api/v1/organizations/{$second->id}/switch")->assertOk()
            ->assertJsonPath('data.membership.roles', ['company_employee']);
        $this->getJson('/api/v1/me/organization-context')->assertOk()->assertJsonPath('data.organization.id', $second->id);
        $this->postJson("/api/v1/organizations/{$other->id}/switch")->assertNotFound();
        $this->getJson("/api/v1/organizations/{$other->id}")->assertNotFound();
        $this->patchJson("/api/v1/organizations/{$other->id}", ['name_en' => 'Unauthorized'])->assertNotFound();
        $this->getJson("/api/v1/organizations/{$other->id}/members")->assertNotFound();
        $this->getJson("/api/v1/organizations/{$other->id}/invitations")->assertNotFound();
        $this->postJson("/api/v1/organizations/{$other->id}/invitations", ['email' => 'other@example.test'])->assertNotFound();
        $this->getJson("/api/v1/organizations/{$second->id}/members")->assertForbidden();
        $this->patchJson("/api/v1/organizations/{$first->id}/members/{$secondMembership->id}", [
            'membership_status' => 'suspended',
        ])->assertNotFound();
        $this->getJson("/api/v1/organizations/{$first->id}/members")->assertOk()->assertJsonCount(1, 'data');

        $secondMembership->update(['membership_status' => 'suspended']);
        $this->getJson('/api/v1/me/organization-context')->assertOk()->assertExactJson(['data' => null])
            ->assertSessionMissing('active_organization');
        $this->getJson("/api/v1/organizations/{$second->id}")->assertNotFound();
        $this->postJson("/api/v1/organizations/{$second->id}/switch")->assertNotFound();
        $this->getJson('/api/v1/organizations')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/organizations/{$first->id}/switch")->assertOk();
        $this->deleteJson('/api/v1/me/organization-context')->assertNoContent()->assertSessionMissing('active_organization');
        $this->membership($first, $otherAdmin, AuthorizationRole::CompanyEmployee);
        $this->postJson("/api/v1/organizations/{$first->id}/switch")->assertOk();
        $this->actingAs($otherAdmin, 'web')->getJson('/api/v1/me/organization-context')
            ->assertOk()->assertExactJson(['data' => null])->assertSessionMissing('active_organization');
    }

    public function test_member_transitions_prevent_privilege_escalation_and_keep_an_active_admin(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create();
        $employee = User::factory()->create();
        $organization = $this->activeOrganization($admin, 'agency');
        $adminMembership = $organization->memberships()->sole();
        $target = $this->membership($organization, $employee, AuthorizationRole::CompanyEmployee);
        $targetPath = "/api/v1/organizations/{$organization->id}/members/{$target->id}";
        $adminPath = "/api/v1/organizations/{$organization->id}/members/{$adminMembership->id}";

        $this->actingAs($employee, 'web')->patchJson($targetPath, ['role' => 'company_admin'])->assertForbidden();
        $this->actingAs($admin, 'web')->patchJson($targetPath, ['role' => 'developer', 'permissions' => ['platform.admin.access']])
            ->assertUnprocessable()->assertJsonValidationErrors(['role', 'permissions']);
        $this->patchJson($adminPath, ['role' => 'company_employee'])->assertConflict();
        $this->patchJson($adminPath, ['membership_status' => 'suspended'])->assertConflict();
        $this->patchJson($targetPath, ['membership_status' => 'suspended'])->assertOk()
            ->assertJsonPath('data.membership_status', 'suspended');
        $this->actingAs($employee, 'web')->getJson("/api/v1/organizations/{$organization->id}")->assertNotFound();
        $this->actingAs($admin, 'web')->patchJson($targetPath, ['membership_status' => 'active', 'role' => 'company_admin'])
            ->assertOk()->assertJsonPath('data.roles', ['company_admin']);
        $this->patchJson($adminPath, ['membership_status' => 'suspended'])->assertOk()
            ->assertJsonPath('data.membership_status', 'suspended');
        $this->getJson("/api/v1/organizations/{$organization->id}/members")->assertNotFound();
        $this->actingAs($employee, 'web')->getJson("/api/v1/organizations/{$organization->id}/members")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_unverified_or_disabled_backup_admins_do_not_count_toward_last_admin(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create();
        $organization = $this->activeOrganization($admin, 'agency');
        $member = $organization->memberships()->sole();
        $unverified = User::factory()->unverified()->create();
        $disabled = User::factory()->create(['status' => 'suspended']);
        $this->membership($organization, $unverified, AuthorizationRole::CompanyAdmin);
        $this->membership($organization, $disabled, AuthorizationRole::CompanyAdmin);

        $this->actingAs($admin, 'web')->patchJson("/api/v1/organizations/{$organization->id}/members/{$member->id}", [
            'membership_status' => 'suspended',
        ])->assertConflict();
        $this->assertDatabaseHas('organization_members', ['id' => $member->id, 'membership_status' => 'active']);
    }

    private function activeOrganization(User $admin, string $slug): Organization
    {
        $organization = Organization::create([
            'created_by' => $admin->id, 'organization_type' => 'company', 'name_ar' => $slug,
            'slug' => $slug, 'status' => 'active',
        ]);
        $this->membership($organization, $admin, AuthorizationRole::CompanyAdmin);

        return $organization;
    }

    private function membership(Organization $organization, User $user, AuthorizationRole $role): OrganizationMember
    {
        $member = $organization->memberships()->create(['user_id' => $user->id, 'membership_status' => 'active']);
        $member->assignRole($role);

        return $member;
    }
}

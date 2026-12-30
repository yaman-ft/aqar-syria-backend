<?php

namespace Tests\Feature;

use App\Enums\AccountCategory;
use App\Enums\AuthorizationRole;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class Phase174AccountArchitectureTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Origin', 'http://localhost:4200');
    }

    public function test_personal_accounts_cannot_apply_or_switch_to_an_organization(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $owner = User::factory()->create(['registration_intent' => 'owner', 'account_category' => AccountCategory::Owner]);
        $organization = Organization::create([
            'created_by' => $owner->id, 'organization_type' => 'agency', 'name_ar' => 'Agency', 'slug' => 'agency', 'status' => 'active',
        ]);

        $this->actingAs($owner, 'web')->postJson('/api/v1/organizations', [
            'organization_type' => 'agency', 'name_ar' => 'Another agency', 'name_en' => 'Another agency',
        ])->assertForbidden();
        $this->actingAs($owner, 'web')->postJson("/api/v1/organizations/{$organization->id}/switch")
            ->assertForbidden();
    }

    public function test_employee_registration_is_invitation_only_and_creates_an_independent_account(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create(['registration_intent' => 'company', 'account_category' => AccountCategory::Company]);
        $organization = Organization::create([
            'created_by' => $admin->id, 'organization_type' => 'agency', 'name_ar' => 'Agency', 'slug' => 'agency', 'status' => 'active',
        ]);
        $organization->memberships()->create(['user_id' => $admin->id])->assignRole(AuthorizationRole::CompanyAdmin);
        $token = bin2hex(random_bytes(32));
        $invitation = $organization->invitations()->create([
            'email' => 'new.employee@example.test', 'token_hash' => hash('sha256', $token),
            'invited_by_membership_id' => $organization->memberships()->sole()->id,
            'expires_at' => now()->addHours(72), 'delivery_confirmed_at' => now(),
        ]);

        $this->postJson('/api/v1/register', [
            'first_name' => 'Public', 'last_name' => 'Employee', 'email' => 'new.employee@example.test',
            'password' => 'Example-Password1', 'password_confirmation' => 'Example-Password1', 'account_type' => 'employee',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/employee-invitations/register', [
            'token' => $token, 'first_name' => 'New', 'last_name' => 'Employee',
            'password' => 'Example-Password1', 'password_confirmation' => 'Example-Password1',
        ])->assertCreated()->assertJsonPath('account.account_category', 'employee');

        $employee = User::where('email', 'new.employee@example.test')->sole();
        $this->assertSame(AccountCategory::Employee, $employee->accountCategory());
        $this->assertFalse($employee->hasAnyRole([AuthorizationRole::PropertyOwner->value, AuthorizationRole::PropertySeeker->value]));
        $this->assertTrue($organization->memberships()->whereBelongsTo($employee)->sole()->hasRole(AuthorizationRole::CompanyEmployee));
        $this->assertDatabaseHas('organization_invitations', ['id' => $invitation->id, 'status' => 'accepted']);
        $this->assertNull($employee->email_verified_at);
    }

    public function test_existing_personal_identity_cannot_be_invited_or_attached(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create(['registration_intent' => 'company', 'account_category' => AccountCategory::Company]);
        $owner = User::factory()->create(['registration_intent' => 'owner', 'account_category' => AccountCategory::Owner]);
        $owner->assignRole(AuthorizationRole::PropertyOwner);
        $organization = Organization::create([
            'created_by' => $admin->id, 'organization_type' => 'agency', 'name_ar' => 'Agency', 'slug' => 'agency', 'status' => 'active',
        ]);
        $organization->memberships()->create(['user_id' => $admin->id])->assignRole(AuthorizationRole::CompanyAdmin);

        $this->actingAs($admin, 'web')->postJson("/api/v1/organizations/{$organization->id}/invitations", ['email' => $owner->email])
            ->assertConflict();
        $this->assertDatabaseMissing('organization_members', ['user_id' => $owner->id]);
    }

    public function test_employee_invitation_can_be_declined_without_creating_an_account(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create(['registration_intent' => 'company', 'account_category' => AccountCategory::Company]);
        $organization = Organization::create([
            'created_by' => $admin->id, 'organization_type' => 'agency', 'name_ar' => 'Agency', 'slug' => 'agency', 'status' => 'active',
        ]);
        $membership = $organization->memberships()->create(['user_id' => $admin->id]);
        $membership->assignRole(AuthorizationRole::CompanyAdmin);
        $token = bin2hex(random_bytes(32));
        $organization->invitations()->create([
            'email' => 'declined.employee@example.test', 'token_hash' => hash('sha256', $token),
            'invited_by_membership_id' => $membership->id, 'expires_at' => now()->addHours(72),
            'delivery_confirmed_at' => now(),
        ]);

        $this->postJson('/api/v1/employee-invitations/decline', ['token' => $token])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('organization_members', 1);
    }
}

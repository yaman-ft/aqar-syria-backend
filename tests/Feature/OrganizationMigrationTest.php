<?php

namespace Tests\Feature;

use App\Enums\AuthorizationRole;
use App\Models\OrganizationMember;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use Tests\IsolatesLegacyMigrations;
use Tests\TestCase;

class OrganizationMigrationTest extends TestCase
{
    use IsolatesLegacyMigrations;

    public function test_hardening_migration_clears_unsupported_badges_and_revokes_unconfirmed_invites(): void
    {
        $migration = 'database/migrations/2026_12_07_000001_harden_organization_verification_and_invitation_delivery.php';
        $previous = collect(glob(database_path('migrations/*.php')))
            ->map(fn (string $path): string => 'database/migrations/'.basename($path))
            ->filter(fn (string $path): bool => $path < $migration)
            ->values()->all();
        $this->artisan('migrate', ['--path' => $previous])->assertSuccessful();

        $founder = User::factory()->create();
        $reviewer = User::factory()->create();
        $id = DB::table('organizations')->insertGetId([
            'created_by' => $founder->id, 'name_ar' => 'Organization', 'slug' => 'approved-org',
            'organization_type' => 'agency', 'status' => 'active', 'verification_status' => 'verified',
            'application_submitted_at' => now(), 'reviewed_at' => now(), 'reviewed_by' => $reviewer->id,
        ]);
        $member = DB::table('organization_members')->insertGetId(['organization_id' => $id, 'user_id' => $founder->id]);
        $invitation = DB::table('organization_invitations')->insertGetId([
            'organization_id' => $id, 'invited_by_membership_id' => $member, 'email' => 'recipient@example.test',
            'token_hash' => hash('sha256', 'legacy-example'), 'status' => 'pending', 'expires_at' => now()->addHour(),
        ]);

        $this->artisan('migrate', ['--path' => $migration])->assertSuccessful();

        $this->assertDatabaseHas('organizations', [
            'id' => $id, 'status' => 'active', 'verification_status' => 'unverified', 'reviewed_by' => $reviewer->id,
        ]);
        $this->assertDatabaseHas('organization_members', ['id' => $member, 'organization_id' => $id]);
        $this->assertDatabaseHas('organization_invitations', ['id' => $invitation, 'status' => 'revoked', 'delivery_confirmed_at' => null]);
    }

    public function test_existing_organizations_and_scoped_roles_survive_the_upgrade(): void
    {
        $legacy = collect(glob(database_path('migrations/*.php')))
            ->filter(fn (string $path): bool => basename($path) < '2026_12_06_000003')
            ->map(fn (string $path): string => 'database/migrations/'.basename($path))
            ->values()->all();

        $this->artisan('migrate', ['--path' => $legacy])->assertSuccessful();
        $this->seed(AuthorizationSeeder::class);
        $user = User::factory()->create();
        $id = DB::table('organizations')->insertGetId([
            'created_by' => $user->id, 'slug' => 'existing-company', 'name_ar' => 'مكتب', 'organization_type' => 'company', 'status' => 'active',
        ]);
        $membershipId = DB::table('organization_members')->insertGetId(['organization_id' => $id, 'user_id' => $user->id]);
        OrganizationMember::findOrFail($membershipId)->assignRole(AuthorizationRole::CompanyAdmin);

        $this->artisan('migrate')->assertSuccessful();
        $this->assertDatabaseHas('organization_members', ['id' => $membershipId, 'organization_id' => $id, 'user_id' => $user->id]);
        $this->assertDatabaseHas('organizations', [
            'id' => $id, 'organization_type' => 'company', 'application_submitted_at' => null, 'verification_status' => 'unverified',
        ]);

        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Origin', 'http://localhost:4200')->actingAs($user, 'web')
            ->getJson("/api/v1/organizations/{$id}/members")->assertOk()
            ->assertJsonPath('data.0.roles', ['company_admin']);
    }
}

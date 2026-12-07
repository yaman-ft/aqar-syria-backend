<?php

namespace Tests\Feature;

use App\Enums\AuthorizationRole;
use App\Models\OrganizationMember;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrganizationMigrationTest extends TestCase
{
    public function test_existing_organizations_and_scoped_roles_survive_the_upgrade(): void
    {
        $legacy = collect(glob(database_path('migrations/*.php')))
            ->map(fn (string $path): string => 'database/migrations/'.basename($path))
            ->reject(fn (string $path): bool => str_contains($path, 'extend_organizations_and_create_invitations'))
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

<?php

namespace Tests\Feature;

use App\Enums\AuthorizationRole;
use App\Filament\Pages\ListOrganizationApplication;
use App\Jobs\DeliverMarketplaceEvent;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class CompanyRegistrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_company_registration_resumes_after_login_and_gains_only_scoped_access_after_filament_review(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $this->withHeader('Origin', 'http://localhost');
        $credentials = ['email' => 'applicant@example.test', 'password' => 'Example-Password1'];
        $this->postJson('/api/v1/register', $credentials + [
            'first_name' => 'Demo', 'last_name' => 'Applicant',
            'password_confirmation' => $credentials['password'], 'account_type' => 'company',
        ])->assertCreated()
            ->assertJsonPath('data.registration_intent', 'company')
            ->assertJsonPath('data.authorization_roles', [])
            ->assertJsonPath('data.email_verified_at', null)
            ->assertJsonPath('data.available_workspaces', []);
        $applicant = User::where('email', $credentials['email'])->sole();
        $this->assertAuthenticatedAs($applicant, 'web');
        $this->assertDatabaseHas('user_profiles', ['user_id' => $applicant->id]);

        $payload = ['name_ar' => 'Demo agency', 'name_en' => 'Demo agency', 'organization_type' => 'agency'];
        $this->postJson('/api/v1/organizations', $payload)->assertForbidden();
        $mail = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame($applicant->email, $mail->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('~href="([^"]+/api/v1/email/verify/[^"]+)"~', $mail->getHtmlBody(), $link));
        $this->getJson(html_entity_decode($link[1]))->assertOk();
        $this->postJson('/api/v1/logout')->assertOk();
        $this->postJson('/api/v1/login', $credentials)->assertOk()
            ->assertJsonPath('data.available_workspaces', ['company_onboarding']);
        $this->patchJson('/api/v1/me', ['first_name' => 'Updated'])->assertOk();
        $this->artisan('authorization:grant-website-admin', [
            'user' => $applicant->id, '--confirm-email' => $applicant->email,
        ])->assertFailed();
        $id = $this->postJson('/api/v1/organizations', $payload)->assertCreated()->json('data.id');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.organization_application.status', 'pending');
        $this->getJson('/api/v1/organization-applications')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/v1/organizations/{$id}")->assertNotFound();
        $this->getJson('/api/v1/me/notifications/unread-count')->assertOk();
        $this->assertDatabaseCount('organization_members', 0);
        $this->postJson('/api/v1/advertiser/properties', [
            'organization_id' => $id,
            'property_type_id' => 1,
            'location_id' => '79c28b8b-b742-4b9e-9de5-0826802dc9f4',
            'total_area' => 100,
            'location_visibility' => 'private',
            'availability_status' => 'available',
        ])->assertNotFound();

        $reviewer = User::factory()->create();
        $reviewer->assignRole(AuthorizationRole::WebsiteAdmin);
        $this->actingAsPanel($reviewer);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListOrganizationApplication::class)->callTableAction('reject', Organization::findOrFail($id), data: [
            'reason' => 'Provide a clearer company name.',
        ])->assertHasNoTableActionErrors();
        $this->flushSession();
        $this->actingAs($applicant->fresh(), 'web')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.organization_application.status', 'rejected')
            ->assertJsonPath('data.organization_application.rejection_reason', 'Provide a clearer company name.');
        $id = $this->postJson('/api/v1/organizations', $payload)->assertCreated()->json('data.id');

        $this->actingAsPanel($reviewer);
        Livewire::test(ListOrganizationApplication::class)->callTableAction('approve', Organization::findOrFail($id))
            ->assertHasNoTableActionErrors();
        $this->flushSession();
        $this->actingAs($applicant->fresh(), 'web')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.organization_application.status', 'active')
            ->assertJsonPath('data.authorization_roles', [])
            ->assertJsonPath('data.available_workspaces', ['organization_workspace'])
            ->assertJsonPath('data.organization_memberships.0.organization_id', $id)
            ->assertJsonPath('data.organization_memberships.0.roles', ['company_admin']);
        $this->getJson("/api/v1/organizations/{$id}")->assertOk()
            ->assertJsonPath('data.verification_status', 'unverified');
        $eventId = DB::table('marketplace_notification_events')->where([
            'type' => 'organization_application', 'subject_id' => $id, 'transition' => 'approved',
        ])->sole()->id;
        app()->call([new DeliverMarketplaceEvent($eventId), 'handle']);
        $this->getJson('/api/v1/me/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 1);

    }

    public function test_legacy_mixed_owner_is_reported_and_cannot_use_an_organization_workspace(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $this->withHeader('Origin', 'http://localhost');
        $legacy = User::factory()->create();
        $legacy->assignRole(AuthorizationRole::PropertyOwner);
        $organization = Organization::create([
            'created_by' => $legacy->id, 'name_en' => 'Legacy agency', 'name_ar' => 'Legacy agency',
            'slug' => 'legacy-agency', 'organization_type' => 'agency', 'status' => 'active',
        ]);
        $member = $organization->memberships()->create([
            'user_id' => $legacy->id, 'membership_status' => 'active', 'joined_at' => now(),
        ]);
        $member->assignRole(AuthorizationRole::CompanyEmployee);
        $this->actingAs($legacy, 'web')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.registration_intent', null)
            ->assertJsonPath('data.authorization_roles', ['property_owner'])
            ->assertJsonPath('data.available_workspaces', ['owner_workspace'])
            ->assertJsonPath('data.account_state', 'legacy_conflict')
            ->assertJsonPath('data.organization_memberships.0.roles', ['company_employee']);
    }
}

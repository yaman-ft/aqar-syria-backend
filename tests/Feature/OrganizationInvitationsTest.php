<?php

namespace Tests\Feature;

use App\Enums\AuthorizationRole;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationMail;
use Database\Seeders\AuthorizationSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OrganizationInvitationsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Origin', 'http://localhost:4200');
    }

    public function test_invitation_is_hashed_email_bound_and_single_use(): void
    {
        $this->seed(AuthorizationSeeder::class);
        Notification::fake();
        $admin = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'invitee@example.test']);
        $other = User::factory()->create();
        $organization = $this->organization($admin);

        $token = $this->issue($admin, $organization, ' INVITEE@EXAMPLE.TEST ');
        $invitation = OrganizationInvitation::sole();
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertSame('invitee@example.test', $invitation->email);
        $this->getJson("/api/v1/organizations/{$organization->id}/invitations")->assertOk()
            ->assertJsonMissingPath('data.0.token_hash')->assertJsonPath('data.0.status', 'pending');
        $this->actingAs($other, 'web')->postJson('/api/v1/invitations/accept', ['token' => $token])->assertNotFound();
        $this->assertDatabaseHas('organization_invitations', ['id' => $invitation->id, 'status' => 'pending']);
        $this->actingAs($invitee, 'web')->postJson('/api/v1/invitations/accept', ['token' => $token])
            ->assertOk()->assertJsonPath('data.status', 'accepted')->assertJsonMissingPath('data.token_hash');

        $member = $organization->memberships()->whereBelongsTo($invitee)->sole();
        $this->assertTrue($member->hasRole(AuthorizationRole::CompanyEmployee));
        $this->assertFalse($member->hasRole(AuthorizationRole::CompanyAdmin));
        $this->assertFalse($invitee->fresh()->hasRole(AuthorizationRole::CompanyEmployee));
        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertConflict();
        $this->postJson('/api/v1/invitations/reject', ['token' => $token])->assertConflict();
        $this->assertDatabaseCount('organization_members', 2);
    }

    public function test_invitation_expires_at_the_exact_boundary_and_can_be_reissued_then_rejected(): void
    {
        $this->seed(AuthorizationSeeder::class);
        Notification::fake();
        $this->freezeSecond();
        $admin = User::factory()->create();
        $invitee = User::factory()->create();
        $organization = $this->organization($admin);

        $firstToken = $this->issue($admin, $organization, $invitee->email);
        $first = OrganizationInvitation::sole();
        $this->travelTo($first->expires_at);
        $this->actingAs($invitee, 'web')->postJson('/api/v1/invitations/accept', ['token' => $firstToken])->assertConflict();
        $newToken = $this->issue($admin, $organization, $invitee->email);
        $this->assertNotSame($firstToken, $newToken);
        $this->assertDatabaseHas('organization_invitations', ['id' => $first->id, 'status' => 'revoked']);

        $this->actingAs($invitee, 'web')->postJson('/api/v1/invitations/reject', ['token' => $newToken])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->postJson('/api/v1/invitations/accept', ['token' => $newToken])->assertConflict();
        $this->assertDatabaseMissing('organization_members', ['organization_id' => $organization->id, 'user_id' => $invitee->id]);
    }

    public function test_invitation_fails_when_the_issuer_membership_is_suspended_or_organization_is_inactive(): void
    {
        $this->seed(AuthorizationSeeder::class);
        Notification::fake();
        $admin = User::factory()->create();
        $recipient = User::factory()->create();
        $organization = $this->organization($admin);
        $token = $this->issue($admin, $organization, $recipient->email);

        $organization->memberships()->sole()->update(['membership_status' => 'suspended']);
        $this->actingAs($recipient, 'web')->postJson('/api/v1/invitations/accept', ['token' => $token])->assertConflict();
        $organization->memberships()->sole()->update(['membership_status' => 'active']);
        $organization->update(['status' => 'suspended']);
        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertNotFound();
        $this->assertDatabaseCount('organization_members', 1);
        $this->assertDatabaseHas('organization_invitations', ['status' => 'pending']);
    }

    public function test_unverified_accounts_cannot_consume_an_invitation(): void
    {
        $this->seed(AuthorizationSeeder::class);
        Notification::fake();
        $admin = User::factory()->create();
        $recipient = User::factory()->unverified()->create();
        $organization = $this->organization($admin);
        $token = $this->issue($admin, $organization, $recipient->email);

        $this->actingAs($recipient, 'web')->postJson('/api/v1/invitations/accept', ['token' => $token])->assertForbidden();
        $this->assertDatabaseHas('organization_invitations', ['status' => 'pending']);
        $this->assertDatabaseCount('organization_members', 1);
    }

    public function test_only_scoped_admins_can_invite_and_mail_logging_is_disabled_for_tokens(): void
    {
        $this->seed(AuthorizationSeeder::class);
        Notification::fake();
        config(['mail.default' => 'failover']);
        $admin = User::factory()->create();
        $employee = User::factory()->create();
        $organization = $this->organization($admin);
        $employeeMember = $organization->memberships()->create(['user_id' => $employee->id]);
        $employeeMember->assignRole(AuthorizationRole::CompanyEmployee);
        $endpoint = "/api/v1/organizations/{$organization->id}/invitations";

        $this->actingAs($employee, 'web')->postJson($endpoint, ['email' => 'invitee@example.test'])->assertForbidden();
        $this->actingAs($admin, 'web')->postJson($endpoint, ['email' => 'invitee@example.test', 'role' => 'company_admin'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson($endpoint, ['email' => $employee->email])->assertConflict();
        $this->postJson($endpoint, ['email' => 'invitee@example.test', 'role' => null])->assertCreated()
            ->assertJsonPath('mail_sent', false)->assertJsonMissingPath('data.token');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.url' => 'log://localhost']);
        $this->postJson($endpoint, ['email' => 'second@example.test'])->assertCreated()->assertJsonPath('mail_sent', false);
        Notification::assertNothingSent();
        $this->assertDatabaseCount('organization_invitations', 2);
    }

    private function issue(User $admin, Organization $organization, string $email): string
    {
        $response = $this->actingAs($admin, 'web')->postJson("/api/v1/organizations/{$organization->id}/invitations", ['email' => $email])
            ->assertCreated()->assertJsonPath('mail_sent', true)->assertJsonMissingPath('data.token')->assertJsonMissingPath('data.token_hash');
        $hash = OrganizationInvitation::findOrFail($response->json('data.id'))->token_hash;
        $token = null;

        Notification::assertSentOnDemand(OrganizationInvitationMail::class, function (
            OrganizationInvitationMail $notification, array $channels, AnonymousNotifiable $notifiable,
        ) use ($email, $hash, &$token): bool {
            parse_str((string) parse_url($notification->toMail($notifiable)->actionUrl, PHP_URL_FRAGMENT), $fragment);
            $candidate = $fragment['token'] ?? '';

            if ($notifiable->routes['mail'] !== strtolower(trim($email)) || hash('sha256', $candidate) !== $hash) {
                return false;
            }

            $token = $candidate;

            return true;
        });

        return $token;
    }

    private function organization(User $admin): Organization
    {
        $organization = Organization::create([
            'created_by' => $admin->id, 'organization_type' => 'agency',
            'name_ar' => 'مكتب عقاري', 'slug' => 'agency', 'status' => 'active',
        ]);
        $organization->memberships()->create(['user_id' => $admin->id])->assignRole(AuthorizationRole::CompanyAdmin);

        return $organization;
    }
}

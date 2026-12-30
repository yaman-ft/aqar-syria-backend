<?php

namespace Tests\Feature;

use App\Enums\AuthorizationRole;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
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
        $admin = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'invitee@example.test', 'account_category' => 'employee']);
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
        $this->freezeSecond();
        $admin = User::factory()->create();
        $invitee = User::factory()->create(['account_category' => 'employee']);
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
        $admin = User::factory()->create();
        $recipient = User::factory()->create(['account_category' => 'employee']);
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
        $admin = User::factory()->create();
        $recipient = User::factory()->unverified()->create(['account_category' => 'employee']);
        $organization = $this->organization($admin);
        $token = $this->issue($admin, $organization, $recipient->email);

        $this->actingAs($recipient, 'web')->postJson('/api/v1/invitations/accept', ['token' => $token])->assertForbidden();
        $this->assertDatabaseHas('organization_invitations', ['status' => 'pending']);
        $this->assertDatabaseCount('organization_members', 1);
    }

    public function test_only_scoped_admins_can_invite_and_mail_logging_is_disabled_for_tokens(): void
    {
        $this->seed(AuthorizationSeeder::class);
        Event::fake([MessageSending::class]);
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
            ->assertJsonPath('mail_sent', false)->assertJsonPath('data.status', 'revoked')->assertJsonMissingPath('data.token');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.url' => 'log://localhost']);
        $this->postJson($endpoint, ['email' => 'second@example.test'])->assertCreated()->assertJsonPath('mail_sent', false);
        config(['mail.default' => 'array', 'mail.to.address' => 'redirect@example.test']);
        $this->postJson($endpoint, ['email' => 'third@example.test'])->assertCreated()->assertJsonPath('mail_sent', false);
        Event::assertNotDispatched(MessageSending::class);
        config(['mail.to' => null]);
        $this->issue($admin, $organization, 'invitee@example.test');
        $this->assertDatabaseCount('organization_invitations', 4);
    }

    public function test_mail_cancellation_revokes_the_invitation_and_reissue_rotates_the_token(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create();
        $recipient = User::factory()->create(['account_category' => 'employee']);
        $organization = $this->organization($admin);
        $cancel = true;
        $original = null;
        Event::listen(MessageSending::class, function (MessageSending $event) use (&$cancel, &$original): ?bool {
            if ($cancel) {
                preg_match('/#token=([a-f0-9]{64})/', $event->message->getHtmlBody(), $matches);
                $original = $matches[1];

                return false;
            }

            return null;
        });

        $this->actingAs($admin, 'web')->postJson("/api/v1/organizations/{$organization->id}/invitations", [
            'email' => $recipient->email,
        ])->assertCreated()->assertJsonPath('mail_sent', false)->assertJsonPath('data.status', 'revoked')
            ->assertJsonPath('data.delivery_confirmed_at', null);
        $this->actingAs($recipient, 'web')->postJson('/api/v1/invitations/accept', ['token' => $original])->assertConflict();
        $cancel = false;
        $replacement = $this->issue($admin, $organization, $recipient->email);
        $this->assertNotSame($original, $replacement);
        $this->actingAs($recipient, 'web')->postJson('/api/v1/invitations/accept', ['token' => $replacement])->assertOk();
    }

    public function test_demoted_issuer_invitations_stay_revoked_after_promotion(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $issuer = User::factory()->create();
        $otherAdmin = User::factory()->create();
        $recipient = User::factory()->create(['account_category' => 'employee']);
        $organization = $this->organization($issuer);
        $member = $organization->memberships()->sole();
        $organization->memberships()->create(['user_id' => $otherAdmin->id])->assignRole(AuthorizationRole::CompanyAdmin);
        $token = $this->issue($issuer, $organization, $recipient->email);
        $path = "/api/v1/organizations/{$organization->id}/members/{$member->id}";

        $this->actingAs($otherAdmin, 'web')->patchJson($path, ['role' => 'company_employee'])->assertOk();
        $this->patchJson($path, ['role' => 'company_admin'])->assertOk();
        $this->actingAs($recipient, 'web')->postJson('/api/v1/invitations/accept', ['token' => $token])->assertConflict();
        $this->assertDatabaseHas('organization_invitations', ['status' => 'revoked']);
    }

    public function test_database_rejects_duplicate_pending_invitations_and_cross_tenant_issuers(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create();
        $organization = $this->organization($admin);
        $other = Organization::create([
            'created_by' => $admin->id, 'organization_type' => 'agency',
            'name_ar' => 'Other', 'slug' => 'other', 'status' => 'active',
        ]);
        $attributes = [
            'organization_id' => $organization->id, 'invited_by_membership_id' => $organization->memberships()->sole()->id,
            'email' => 'same@example.test', 'expires_at' => now()->addHour(),
        ];
        DB::table('organization_invitations')->insert([...$attributes, 'token_hash' => hash('sha256', 'first')]);

        foreach ([
            [...$attributes, 'token_hash' => hash('sha256', 'duplicate')],
            [...$attributes, 'organization_id' => $other->id, 'token_hash' => hash('sha256', 'wrong-tenant')],
        ] as $invalid) {
            try {
                DB::transaction(fn () => DB::table('organization_invitations')->insert($invalid));
                $this->fail('The database accepted an invalid invitation.');
            } catch (QueryException $error) {
                $this->assertStringStartsWith('23', $error->getCode());
            }
        }

        DB::table('organization_invitations')->insert([
            ...$attributes, 'status' => 'revoked', 'token_hash' => hash('sha256', 'history'),
        ]);
        $this->assertDatabaseCount('organization_invitations', 2);
    }

    private function issue(User $admin, Organization $organization, string $email): string
    {
        $response = $this->actingAs($admin, 'web')->postJson("/api/v1/organizations/{$organization->id}/invitations", ['email' => $email])
            ->assertCreated()->assertJsonPath('mail_sent', true)->assertJsonMissingPath('data.token')->assertJsonMissingPath('data.token_hash');
        $hash = OrganizationInvitation::findOrFail($response->json('data.id'))->token_hash;
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame(strtolower(trim($email)), $message->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('/#token=([a-f0-9]{64})/', $message->getHtmlBody(), $matches));
        $this->assertTrue(hash_equals($hash, hash('sha256', $matches[1])));

        return $matches[1];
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

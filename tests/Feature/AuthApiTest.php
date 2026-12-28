<?php

namespace Tests\Feature;

use App\Enums\AuthorizationRole;
use App\Models\User;
use App\Models\UserProfile;
use Database\Seeders\AuthorizationSeeder;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Origin', 'http://localhost:4200');
    }

    public function test_registration_creates_a_seeker_and_sends_verification_notification(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/register', $this->registration())
            ->assertCreated()->assertJsonPath('data.email', 'ahmad@example.test')
            ->assertJsonPath('data.roles', ['seeker'])
            ->assertJsonPath('data.authorization_roles', ['property_seeker']);

        $user = User::where('email', 'ahmad@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('property_seeker'));
        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id]);
        $this->assertAuthenticatedAs($user, 'web');
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_rejects_a_password_without_complexity(): void
    {
        $this->postJson('/api/v1/register', $this->registration([
            'password' => 'lowercase-only', 'password_confirmation' => 'lowercase-only',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertGuest('web');
    }

    public function test_registration_rejects_a_normalized_duplicate_even_for_legacy_deleted_accounts(): void
    {
        User::factory()->create(['email' => 'Ahmad@Example.test'])->delete();

        $this->postJson('/api/v1/register', $this->registration(['email' => '  AHMAD@example.test  ']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_mail_failure_after_commit_returns_created_and_allows_resending(): void
    {
        $this->mock(MailChannel::class, fn ($mail) => $mail->shouldReceive('send')->twice()
            ->andThrow(new TransportException('Test transport unavailable.')));

        $registration = $this->registration(['account_type' => 'owner', 'phone' => '+31 20 123 4567']);
        $this->postJson('/api/v1/register', $registration)->assertCreated()
            ->assertJsonPath('data.authorization_roles', ['property_owner'])
            ->assertJsonPath('data.email_verified_at', null);
        $user = User::where('email', 'ahmad@example.test')->sole();
        $this->assertTrue(Hash::check($registration['password'], $user->password));
        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id]);
        $this->assertSame($registration['phone'], $user->phone);
        $this->assertAuthenticatedAs($user, 'web');
        $this->postJson('/api/v1/register', $registration)->assertConflict();
        $this->assertDatabaseCount('users', 1);
        $this->actingAs($user, 'web')->postJson('/api/v1/email/verification-notification')
            ->assertServiceUnavailable()
            ->assertExactJson(['message' => 'Verification email is temporarily unavailable.']);
    }

    public function test_resend_does_not_duplicate_queued_verification(): void
    {
        config(['queue.default' => 'database']);
        Notification::fake();

        $this->postJson('/api/v1/register', $this->registration())->assertCreated();
        $user = User::where('email', 'ahmad@example.test')->sole();
        $this->assertDatabaseCount('jobs', 1);
        Notification::assertNothingSent();

        $this->actingAs($user, 'web')->postJson('/api/v1/email/verification-notification')->assertOk();
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_failed_profile_creation_rolls_back_registration_and_skips_verification(): void
    {
        Notification::fake();
        UserProfile::creating(fn () => throw new RuntimeException('Profile insert failed.'));

        $this->postJson('/api/v1/register', $this->registration())->assertInternalServerError();

        $this->assertDatabaseCount('users', 0);
        Notification::assertNothingSent();
    }

    public function test_login_me_and_logout_use_the_session_guard(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'User@Example.test',
            'password' => 'Strong-password-123',
            'remember_token' => null,
        ]);
        $this->withSession(['_token' => 'before-login']);
        $oldSessionId = session()->getId();

        $this->postJson('/api/v1/login', ['email' => ' USER@example.test ', 'password' => 'Strong-password-123'])
            ->assertOk()->assertJsonPath('data.email', $user->email)
            ->assertCookieMissing(Auth::guard('web')->getRecallerName());
        $this->assertNotSame($oldSessionId, session()->getId());
        $this->assertNull($user->fresh()->remember_token);
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $token = session()->token();
        $this->postJson('/api/v1/logout')->assertOk();
        $this->assertNotSame($token, session()->token());
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_login_can_explicitly_remember_the_user(): void
    {
        $user = User::factory()->create(['password' => 'Strong-password-123']);

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'Strong-password-123', 'remember_me' => true])
            ->assertOk()->assertCookie(Auth::guard('web')->getRecallerName());
        $this->assertNotEmpty($user->fresh()->remember_token);
    }

    public function test_nonstateful_auth_mutation_is_rejected(): void
    {
        $this->withHeader('Origin', 'https://untrusted.example.test')
            ->postJson('/api/v1/register', $this->registration())->assertUnauthorized();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_disabled_accounts_cannot_login(): void
    {
        $user = User::factory()->create(['status' => 'suspended', 'password' => 'Strong-password-123']);

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'Strong-password-123'])
            ->assertForbidden();
    }

    public function test_website_administrator_cannot_create_a_marketplace_session(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create(['password' => 'Strong-password-123'])
            ->assignRole(AuthorizationRole::WebsiteAdmin);

        $this->postJson('/api/v1/login', [
            'email' => $admin->email,
            'password' => 'Strong-password-123',
        ])->assertForbidden();

        $this->assertGuest('web');
    }

    #[TestWith(['suspended', 403])]
    #[TestWith(['inactive', 403])]
    #[TestWith(['deleted', 401])]
    public function test_an_existing_session_cannot_access_a_disabled_account(string $state, int $expectedStatus): void
    {
        $user = User::factory()->create(['password' => 'Strong-password-123']);
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'Strong-password-123'])->assertOk();

        if ($state === 'deleted') {
            $user->delete();
        } else {
            $user->forceFill(['status' => $state])->save();
        }

        Auth::forgetGuards();
        $this->getJson('/api/v1/me')->assertStatus($expectedStatus);
        $this->assertGuest('web');
    }

    #[TestWith(['admin'])]
    #[TestWith(['website_admin'])]
    #[TestWith(['company_admin'])]
    #[TestWith(['company_employee'])]
    #[TestWith(['developer'])]
    #[TestWith(['guest'])]
    public function test_registration_rejects_privileged_public_account_types(string $accountType): void
    {
        $this->postJson('/api/v1/register', $this->registration(['account_type' => $accountType]))
            ->assertUnprocessable()->assertJsonValidationErrors('account_type');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_ignores_privileged_fields_for_an_owner(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/register', $this->registration([
            'account_type' => 'owner',
            'role' => 'admin',
            'roles' => ['admin'],
            'status' => 'suspended',
            'organization_id' => 1,
            'email_verified_at' => now()->toISOString(),
        ]))->assertCreated()->assertJsonPath('data.roles', ['owner'])->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.authorization_roles', ['property_owner'])
            ->assertJsonPath('data.email_verified_at', null);
    }

    public function test_signed_email_verification_rejects_unsigned_and_expired_links(): void
    {
        $user = User::factory()->unverified()->create();
        $params = ['id' => $user->id, 'hash' => sha1($user->email)];

        $this->getJson(route('verification.verify', $params))->assertForbidden();
        $this->getJson(URL::temporarySignedRoute('verification.verify', now()->subMinute(), $params))->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), $params);
        $this->getJson($url)->assertOk();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->getJson($url)->assertOk()->assertJsonPath('message', 'Email already verified.');
    }

    public function test_browser_verification_redirects_to_the_configured_marketplace(): void
    {
        config(['app.spa_url' => 'https://marketplace.example.test']);
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->get($url, ['Accept' => 'text/html'])->assertRedirect('https://marketplace.example.test/dashboard')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertGuest('web');
        $this->get($url, ['Accept' => '*/*'])->assertOk()
            ->assertJsonPath('message', 'Email already verified.');
    }

    public function test_only_authenticated_unverified_accounts_receive_resends(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/v1/email/verification-notification')->assertUnauthorized();
        $this->actingAs($user, 'web')->postJson('/api/v1/email/verification-notification')->assertOk();
        $user->markEmailAsVerified();
        $this->postJson('/api/v1/email/verification-notification')->assertOk();

        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_protected_marketplace_middleware_requires_verified_email(): void
    {
        Route::get('/api/test-marketplace-access', fn () => response()->noContent())
            ->middleware(['api', 'marketplace.auth']);

        $user = User::factory()->unverified()->create();
        $this->actingAs($user, 'web')->getJson('/api/test-marketplace-access')->assertForbidden();

        $user->markEmailAsVerified();
        $this->getJson('/api/test-marketplace-access')->assertNoContent();
    }

    public function test_password_reset_consumes_the_token_and_revokes_credentials(): void
    {
        Notification::fake();
        Event::fake([PasswordReset::class]);
        $user = User::factory()->create(['email' => 'Legacy@Example.test', 'remember_token' => 'old-remember-token']);
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert([
            'id' => 'other-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => $user->getMorphClass(), 'tokenable_id' => $user->id,
            'name' => 'legacy', 'token' => hash('sha256', 'legacy-token'),
        ]);

        $unknown = $this->postJson('/api/v1/forgot-password', ['email' => 'unknown@example.test'])->assertOk();
        $this->postJson('/api/v1/forgot-password', ['email' => ' LEGACY@example.test '])
            ->assertOk()->assertExactJson($unknown->json());
        Notification::assertSentTo($user, ResetPassword::class);
        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $payload = [
            'email' => 'LEGACY@example.test', 'token' => $notification->token,
            'password' => 'New-long-password-123', 'password_confirmation' => 'New-long-password-123',
        ];

        $this->postJson('/api/v1/reset-password', $payload)->assertOk();
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        Event::assertDispatched(PasswordReset::class);
        $this->postJson('/api/v1/reset-password', $payload)->assertUnprocessable();
    }

    private function registration(array $overrides = []): array
    {
        return array_replace([
            'first_name' => 'Ahmad',
            'last_name' => 'Khalil',
            'email' => 'AHMAD@example.test',
            'password' => 'Strong-password-123',
            'password_confirmation' => 'Strong-password-123',
            'account_type' => 'seeker',
        ], $overrides);
    }
}

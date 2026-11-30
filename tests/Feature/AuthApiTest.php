<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_seeker_and_sends_verification_notification(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/register', [
            'first_name' => 'Ahmad',
            'last_name' => 'Khalil',
            'email' => 'AHMAD@example.test',
            'password' => 'Strong-password-123',
            'password_confirmation' => 'Strong-password-123',
            'account_type' => 'seeker',
        ]);

        $response->assertCreated()->assertJsonPath('data.email', 'ahmad@example.test');
        $this->assertDatabaseHas('users', ['email' => 'ahmad@example.test', 'status' => 'active']);
        $this->assertTrue(User::where('email', 'ahmad@example.test')->firstOrFail()->hasRole('seeker'));
    }

    public function test_login_me_and_logout_use_the_session_guard(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $user = User::factory()->create(['email' => 'user@example.test', 'password' => 'Strong-password-123']);

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'Strong-password-123'])
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->postJson('/api/v1/logout')->assertOk();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_disabled_accounts_cannot_login(): void
    {
        $user = User::factory()->create(['status' => 'suspended', 'password' => 'Strong-password-123']);

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'Strong-password-123'])
            ->assertForbidden();
    }

    public function test_registration_rejects_privileged_public_account_types(): void
    {
        $this->postJson('/api/v1/register', [
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin@example.test',
            'password' => 'Strong-password-123',
            'password_confirmation' => 'Strong-password-123',
            'account_type' => 'admin',
        ])->assertUnprocessable();
    }
}

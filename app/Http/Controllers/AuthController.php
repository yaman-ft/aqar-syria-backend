<?php

namespace App\Http\Controllers;

use App\Actions\RegisterUser;
use App\Actions\ResetUserPassword;
use App\Enums\AuthorizationRole;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Jobs\SendEmailVerification;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterUser $registerUser): JsonResponse
    {
        $guard = Auth::guard('web');

        $user = $registerUser->handle($request->validated());
        $request->session()->forget(['admin.panel_user', 'admin.panel_session', 'active_organization']);
        $guard->login($user);

        return response()->json(['data' => new UserResource($user->load('roles', 'profile')), 'message' => 'Account created. Verify your email to continue.'], 201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::findByNormalizedEmail($request->validated('email'));

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            return response()->json(['message' => 'The provided credentials are incorrect.'], 422);
        }

        abort_unless($user->isActive(), 403, 'This account is not active.');

        abort_if($user->hasRole(AuthorizationRole::WebsiteAdmin->value, AuthorizationRole::GUARD), 403,
            'Website administrator accounts must use the administration panel.');

        $guard = Auth::guard('web');
        $guard->logoutCurrentDevice();
        $request->session()->forget(['admin.panel_user', 'admin.panel_session', 'active_organization']);
        $guard->login($user, $request->boolean('remember_me'));
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json(['data' => new UserResource($user->load('roles', 'profile'))]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('roles', 'profile'));
    }

    public function forgotPassword(ForgotPasswordRequest $request, Timebox $timebox): JsonResponse
    {
        $timebox->call(function () use ($request): void {
            $user = User::findByNormalizedEmail($request->validated('email'));

            if ($user?->isActive() && ! $user->hasRole(AuthorizationRole::WebsiteAdmin->value, AuthorizationRole::GUARD)) {
                try {
                    Password::sendResetLink(['email' => $user->email, 'status' => User::ACTIVE]);
                } catch (TransportExceptionInterface) {
                    Log::warning('Password reset email transport failed.');
                }
            }
        }, 250000);

        return response()->json(['message' => 'If the email exists, a password reset link has been sent.']);
    }

    public function resetPassword(ResetPasswordRequest $request, ResetUserPassword $resetPassword): JsonResponse
    {
        $user = $resetPassword->handle($request->validated());

        if (! $user) {
            return response()->json(['message' => 'The reset token is invalid or expired.'], 422);
        }

        if (Auth::guard('web')->id() === $user->getKey()) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Password reset successfully.']);
    }

    public function verify(Request $request, int $id, string $hash): JsonResponse|RedirectResponse
    {
        $user = User::findOrFail($id);
        abort_unless($user->isActive() && hash_equals($hash, sha1($user->getEmailForVerification())), 403);

        $alreadyVerified = $user->hasVerifiedEmail();
        $verified = ! $alreadyVerified
            && User::whereKey($user->getKey())->where('status', User::ACTIVE)->where('email', $user->email)
                ->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
        if ($verified) {
            event(new Verified($user->refresh()));
        } elseif (! $alreadyVerified) {
            $user->refresh();
            abort_unless($user->isActive() && $user->hasVerifiedEmail()
                && hash_equals($hash, sha1($user->getEmailForVerification())), 403);
        }

        if ($request->prefers(['application/json', 'text/html']) === 'text/html') {
            return redirect()->away(rtrim(config('app.spa_url'), '/').'/dashboard')
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->json(['message' => $verified ? 'Email verified successfully.' : 'Email already verified.']);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            try {
                SendEmailVerification::dispatch($user->id);
            } catch (Throwable) {
                Log::warning('Email verification resend could not be dispatched.', ['user_id' => $user->id]);

                return response()->json(['message' => 'Verification email is temporarily unavailable.'], 503);
            }
        }

        return response()->json(['message' => 'If verification is pending, a new email was requested.']);
    }
}

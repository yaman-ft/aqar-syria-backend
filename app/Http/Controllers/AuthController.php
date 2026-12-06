<?php

namespace App\Http\Controllers;

use App\Actions\RegisterUser;
use App\Actions\ResetUserPassword;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterUser $registerUser): JsonResponse
    {
        $user = $registerUser->handle($request->validated());

        return response()->json(['data' => new UserResource($user->load('roles')), 'message' => 'Registration successful. Please verify your email.'], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::findByNormalizedEmail($request->validated('email'));

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            return response()->json(['message' => 'The provided credentials are incorrect.'], 422);
        }

        abort_unless($user->isActive(), 403, 'This account is not active.');

        $guard = Auth::guard('web');
        $guard->logoutCurrentDevice();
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

            if ($user?->isActive()) {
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

    public function verify(int $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);
        abort_unless($user->isActive() && hash_equals($hash, sha1($user->getEmailForVerification())), 403);

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email already verified.']);
        }

        if (User::whereKey($user->getKey())->where('status', User::ACTIVE)->where('email', $user->email)
            ->whereNull('email_verified_at')->update(['email_verified_at' => now()])) {
            event(new Verified($user->refresh()));
        }

        return response()->json(['message' => 'Email verified successfully.']);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->json(['message' => 'If verification is pending, a link has been sent.']);
    }
}

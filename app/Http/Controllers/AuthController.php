<?php

namespace App\Http\Controllers;

use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $role = $data['account_type'];
        unset($data['account_type']);
        $data['name'] = trim($data['first_name'].' '.$data['last_name']);
        $data['email'] = Str::lower($data['email']);
        $user = User::create($data);
        $user->profile()->create();
        Role::findOrCreate($role, 'web');
        $user->assignRole($role);
        $user->sendEmailVerificationNotification();

        return response()->json(['data' => new UserResource($user->load('roles')), 'message' => 'Registration successful. Please verify your email.'], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', Str::lower($request->string('email')->toString()))->first();
        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            return response()->json(['message' => 'The provided credentials are incorrect.'], 422);
        }
        if ($user->status !== 'active') {
            return response()->json(['message' => 'This account is not active.'], 403);
        }

        $request->session()->regenerate();
        auth('web')->login($user, true);
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json(['data' => new UserResource($user->load('roles', 'profile'))]);
    }

    public function logout(Request $request): JsonResponse
    {
        auth('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('roles', 'profile'));
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->only('email'));

        return response()->json(['message' => 'If the email exists, a password reset link has been sent.']);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset($request->validated(), function (User $user, string $password) {
            $user->forceFill(['password' => $password])->save();
        });
        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => 'The reset token is invalid or expired.'], 422);
        }

        return response()->json(['message' => 'Password reset successfully.']);
    }

    public function verify(Request $request, int $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);
        abort_unless(hash_equals($hash, sha1($user->getEmailForVerification())), 403);
        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email already verified.']);
        }
        $user->markEmailAsVerified();
        event(new Verified($user));

        return response()->json(['message' => 'Email verified successfully.']);
    }
}

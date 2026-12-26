<?php

namespace App\Actions;

use App\Enums\AuthorizationRole;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ResetUserPassword
{
    public function handle(#[\SensitiveParameter] array $credentials): ?User
    {
        return DB::transaction(function () use ($credentials): ?User {
            $matches = User::emailMatches($credentials['email'])->limit(2)->lockForUpdate()->get();
            $user = $matches->count() === 1 ? $matches->first() : null;

            if (! $user?->isActive() || $user->hasRole(AuthorizationRole::WebsiteAdmin->value, AuthorizationRole::GUARD)) {
                return null;
            }

            $credentials['email'] = $user->email;

            $status = Password::reset($credentials, function (User $user, #[\SensitiveParameter] string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))
                        ->where('user_id', $user->getAuthIdentifier())->delete();
                }

                DB::table('personal_access_tokens')
                    ->whereIn('tokenable_type', array_unique([$user->getMorphClass(), User::class]))
                    ->where('tokenable_id', $user->getKey())
                    ->delete();

                DB::afterCommit(fn () => event(new PasswordReset($user)));
            });

            return $status === Password::PASSWORD_RESET ? $user : null;
        });
    }
}

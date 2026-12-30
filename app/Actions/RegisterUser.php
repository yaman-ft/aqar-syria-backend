<?php

namespace App\Actions;

use App\Enums\AccountCategory;
use App\Enums\AuthorizationRole;
use App\Enums\RegistrationIntent;
use App\Jobs\SendEmailVerification;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Throwable;

class RegisterUser
{
    public function handle(#[\SensitiveParameter] array $data): User
    {
        $accountType = $data['account_type'] ?? null;
        $intent = is_string($accountType) ? RegistrationIntent::tryFrom($accountType) : null;

        if ($intent === null) {
            throw ValidationException::withMessages(['account_type' => __('validation.in', ['attribute' => 'account type'])]);
        }

        try {
            return DB::transaction(function () use ($data, $intent): User {
                $data['name'] = trim($data['first_name'].' '.$data['last_name']);
                $data['password'] = Hash::make($data['password']);
                $user = new User(Arr::except($data, 'account_type'));
                $user->forceFill([
                    'registration_intent' => $intent,
                    'account_category' => AccountCategory::from($intent->value),
                ])->save();
                $user->profile()->create();
                if ($role = $intent->initialRole()) {
                    $user->assignRole(Role::firstOrCreate(['name' => $role->value, 'guard_name' => AuthorizationRole::GUARD]));
                }

                DB::afterCommit(function () use ($user): void {
                    try {
                        SendEmailVerification::dispatch($user->id);
                    } catch (Throwable) {
                        // Registration has committed. The user can request another verification email.
                        Log::warning('Initial email verification could not be dispatched.', ['user_id' => $user->id]);
                    }
                });

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! User::withTrashed()->emailMatches($data['email'])->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => 'email'])]);
        }
    }
}

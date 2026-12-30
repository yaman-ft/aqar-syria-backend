<?php

namespace App\Actions;

use App\Enums\AccountCategory;
use App\Enums\AuthorizationRole;
use App\Enums\InvitationStatus;
use App\Enums\MembershipStatus;
use App\Jobs\SendEmailVerification;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class RegisterInvitedEmployee
{
    public function handle(#[\SensitiveParameter] string $token, array $data): User
    {
        $hash = hash('sha256', $token);
        $organizationId = OrganizationInvitation::where('token_hash', $hash)->value('organization_id');
        abort_if($organizationId === null, 404, 'Invitation not found.');

        try {
            return DB::transaction(function () use ($hash, $organizationId, $data): User {
                $organization = Organization::where('status', Organization::ACTIVE)->lockForUpdate()->findOrFail($organizationId);
                $invitation = $organization->invitations()->where('token_hash', $hash)->lockForUpdate()->firstOrFail();

                abort_unless($invitation->status === InvitationStatus::Pending
                    && $invitation->delivery_confirmed_at !== null && $invitation->expires_at->isFuture(),
                    409, 'This invitation has expired or has already been used.');

                if (User::withTrashed()->emailMatches($invitation->email)->exists()) {
                    throw ValidationException::withMessages(['email' => 'This invitation email already belongs to an account.']);
                }

                $user = new User(Arr::only($data, ['first_name', 'last_name', 'phone']));
                $user->forceFill([
                    'name' => trim($data['first_name'].' '.$data['last_name']),
                    'email' => $invitation->email,
                    'password' => Hash::make($data['password']),
                    'account_category' => AccountCategory::Employee,
                ])->save();
                $user->profile()->create();

                $membership = $organization->memberships()->create([
                    'user_id' => $user->id,
                    'membership_status' => MembershipStatus::Active->value,
                    'joined_at' => now(),
                ]);
                $membership->assignRole(AuthorizationRole::CompanyEmployee);

                $invitation->forceFill([
                    'status' => InvitationStatus::Accepted,
                    'responded_at' => now(),
                    'responded_by' => $user->id,
                ])->save();

                DB::afterCommit(function () use ($user): void {
                    try {
                        SendEmailVerification::dispatch($user->id);
                    } catch (Throwable) {
                        Log::warning('Employee email verification could not be dispatched.', ['user_id' => $user->id]);
                    }
                });

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['email' => 'This invitation email already belongs to an account.']);
        }
    }
}

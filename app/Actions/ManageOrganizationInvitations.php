<?php

namespace App\Actions;

use App\Authorization\AccountCompatibility;
use App\Enums\AuthorizationRole;
use App\Enums\InvitationStatus;
use App\Enums\MembershipStatus;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationMail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

class ManageOrganizationInvitations
{
    /** @return array{OrganizationInvitation, bool} */
    public function invite(User $actor, Organization $organization, string $email): array
    {
        $token = bin2hex(random_bytes(32));
        $invitation = DB::transaction(function () use ($actor, $organization, $email, $token): OrganizationInvitation {
            $locked = Organization::lockForUpdate()->findOrFail($organization->id);
            Gate::forUser($actor)->authorize('manageMembers', $locked);
            $inviter = $locked->memberships()->whereBelongsTo($actor)->sole();

            $existing = User::findByNormalizedEmail($email);
            abort_if($existing !== null && ! AccountCompatibility::invitationEligible($existing), 409,
                'This email belongs to an incompatible account.');

            abort_if($locked->memberships()->whereHas('user', fn (Builder $user) => $user->emailMatches($email))->exists(),
                409, 'This email already belongs to a member of the organization.');

            $locked->invitations()->where('email', $email)->where('status', InvitationStatus::Pending->value)
                ->update(['status' => InvitationStatus::Revoked->value]);

            return $locked->invitations()->create([
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'invited_by_membership_id' => $inviter->id,
                'expires_at' => now()->addHours(72),
            ]);
        });

        $sent = $this->send($invitation, $organization->name_ar, $token);

        DB::transaction(function () use ($organization, $invitation, $sent): void {
            $locked = Organization::lockForUpdate()->findOrFail($organization->id);
            $locked->invitations()->whereKey($invitation->id)->where('status', InvitationStatus::Pending->value)
                ->update($sent ? ['delivery_confirmed_at' => now()] : ['status' => InvitationStatus::Revoked->value]);
        });

        return [$invitation->refresh(), $sent];
    }

    public function respond(User $recipient, #[\SensitiveParameter] string $token, bool $accept): OrganizationInvitation
    {
        $hash = hash('sha256', $token);
        $organizationId = OrganizationInvitation::where('token_hash', $hash)->value('organization_id');
        abort_if($organizationId === null, 404);

        return DB::transaction(function () use ($recipient, $organizationId, $hash, $accept): OrganizationInvitation {
            $organization = Organization::where('status', Organization::ACTIVE)->lockForUpdate()->findOrFail($organizationId);
            $invitation = $organization->invitations()->where('token_hash', $hash)->lockForUpdate()->firstOrFail();
            $account = User::lockForUpdate()->findOrFail($recipient->id);
            $intended = User::findByNormalizedEmail($invitation->email);
            abort_unless($intended?->is($account), 404);

            abort_unless($account->isActive() && $account->hasVerifiedEmail(), 403);
            abort_if($account->hasRole(AuthorizationRole::WebsiteAdmin), 403);
            abort_unless(AccountCompatibility::invitationEligible($account), 409,
                'Use the dedicated employee registration flow for this invitation.');
            abort_if($account->organizations()->exists(), 409, 'This employee already has an organization membership.');
            abort_unless($invitation->status === InvitationStatus::Pending
                && $invitation->delivery_confirmed_at !== null && $invitation->expires_at->isFuture(),
                409, 'This invitation has expired or has already been used.');

            $inviter = $organization->memberships()->with('user')->findOrFail($invitation->invited_by_membership_id);
            abort_unless($inviter->user && Gate::forUser($inviter->user)->allows('manageMembers', $organization),
                409, 'This invitation is no longer available.');

            if ($accept) {
                abort_if($organization->memberships()->whereBelongsTo($account)->exists(), 409, 'You already belong to this organization.');
                $membership = $organization->memberships()->create([
                    'user_id' => $account->id,
                    'membership_status' => MembershipStatus::Active->value,
                    'joined_at' => now(),
                ]);
                $membership->assignRole(AuthorizationRole::CompanyEmployee);
            }

            $invitation->forceFill([
                'status' => $accept ? InvitationStatus::Accepted : InvitationStatus::Rejected,
                'responded_at' => now(),
                'responded_by' => $account->id,
            ])->save();

            return $invitation;
        });
    }

    public function decline(#[\SensitiveParameter] string $token): OrganizationInvitation
    {
        $hash = hash('sha256', $token);
        $organizationId = OrganizationInvitation::where('token_hash', $hash)->value('organization_id');
        abort_if($organizationId === null, 404);

        return DB::transaction(function () use ($organizationId, $hash): OrganizationInvitation {
            $organization = Organization::where('status', Organization::ACTIVE)->lockForUpdate()->findOrFail($organizationId);
            $invitation = $organization->invitations()->where('token_hash', $hash)->lockForUpdate()->firstOrFail();
            abort_unless($invitation->status === InvitationStatus::Pending
                && $invitation->delivery_confirmed_at !== null && $invitation->expires_at->isFuture(),
                409, 'This invitation has expired or has already been used.');

            $invitation->forceFill([
                'status' => InvitationStatus::Rejected,
                'responded_at' => now(),
            ])->save();

            return $invitation;
        });
    }

    private function send(OrganizationInvitation $invitation, string $organizationName, #[\SensitiveParameter] string $token): bool
    {
        try {
            $mailer = Mail::getDefaultDriver();
            if (config('mail.to.address') || config("mail.mailers.{$mailer}.to.address")) {
                return false;
            }

            $transport = Mail::mailer($mailer)->getSymfonyTransport();

            // Log and composite transports can disclose the invitation URL in application logs.
            if ($transport::class !== EsmtpTransport::class
                && ! ($transport::class === ArrayTransport::class && app()->environment('testing'))) {
                return false;
            }

            return app(MailChannel::class)->send(
                Notification::route('mail', $invitation->email),
                new OrganizationInvitationMail($organizationName, $token, $mailer),
            ) !== null;
        } catch (TransportExceptionInterface|InvalidArgumentException) {
            Log::warning('Organization invitation mail transport failed.');

            return false;
        }
    }
}

<?php

namespace App\Actions;

use App\Models\ContactRequest;
use App\Models\Listing;
use App\Models\ListingReport;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Policies\ContactRequestPolicy;
use App\Policies\ListingPolicy;
use App\Policies\TrustPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MarketplaceNotificationRecipients
{
    /** @return iterable<User> */
    public function resolve(object $event, ?int $only = null): iterable
    {
        $users = User::query()->where('status', User::ACTIVE)->whereNotNull('email_verified_at')->when($only, fn ($query) => $query->whereKey($only));
        $id = $event->subject_id;
        if ($event->type === 'organization_application') {
            $org = Organization::query()->find($id);
            if ($org && $event->transition === 'rejected' && $org->status === 'rejected') {
                yield from $users->whereKey($org->created_by)->cursor();
            }
            if ($org && $event->transition === 'approved' && $org->status === 'active') {
                foreach ($this->advertisers($users, $org->id, null) as $user) {
                    if (app(TrustPolicy::class)->organization($user, $org)) {
                        yield $user;
                    }
                }
            }

            return;
        }
        if ($event->type === 'verification') {
            $record = VerificationRequest::query()->find($id);
            $action = app(ManageVerification::class);
            // The verification ID and outcome stay private if the submitter lost subject access.
            foreach ($record ? $users->whereKey($record->submitter_id)->cursor() : [] as $user) {
                try {
                    $action->authorizeRead($user, $record);
                } catch (HttpException|ModelNotFoundException) {
                    continue;
                }
                yield $user;
            }

            return;
        }
        if ($event->type === 'report') {
            $reporter = ListingReport::query()->whereKey($id)->value('reporter_id');
            if ($reporter) {
                yield from $users->whereKey($reporter)->cursor();
            }

            return;
        }
        if ($event->type === 'contact') {
            $contact = ContactRequest::query()->find($id);
            if (! $contact) {
                return;
            }
            if ($event->recipient_user_id !== null) {
                $recipient = $users->whereKey($event->recipient_user_id)->first();
                if (! $recipient) {
                    return;
                }
                if (in_array($event->transition, ['sent', 'approved', 'rejected', 'revoked', 'contacted', 'closed'], true)) {
                    if ((int) $contact->seeker_id === (int) $recipient->id && app(ContactRequestPolicy::class)->seeker($recipient)) {
                        yield $recipient;
                    }

                    return;
                }
                if (str_ends_with($event->transition, '_confirmed')
                    && app(ContactRequestPolicy::class)->advertiserRequests($recipient)->whereKey($id)->exists()) {
                    yield $recipient;
                }

                return;
            }
            if ($event->transition === 'sent') {
                foreach ($users->whereKey($contact->seeker_id)->cursor() as $user) {
                    if (app(ContactRequestPolicy::class)->seeker($user)) {
                        yield $user;
                    }
                }

                return;
            }
            if ($event->transition !== 'created') {
                foreach ($users->whereKey($contact->seeker_id)->cursor() as $user) {
                    if (app(ContactRequestPolicy::class)->seeker($user)) {
                        yield $user;
                    }
                }

                return;
            }
            foreach ($this->advertisers($users, $contact->organization_id, $contact->recipient_user_id) as $user) {
                if (app(ContactRequestPolicy::class)->advertiserRequests($user)->whereKey($id)->exists()) {
                    yield $user;
                }
            }

            return;
        }

        $listing = Listing::query()->find($id);
        if (! $listing || ($event->type === 'listing_reminder' && ! $this->currentReminder($event, $listing))) {
            return;
        }
        $property = $listing->property;
        if (! $property) {
            return;
        }
        foreach ($this->advertisers($users, $listing->organization_id, $property->owner_user_id) as $user) {
            if (app(ListingPolicy::class)->visibleTo($user)->whereKey($id)->exists()) {
                yield $user;
            }
        }
    }

    private function currentReminder(object $event, Listing $listing): bool
    {
        if ($listing->expires_at?->format('YmdHis.u') !== $event->cycle || ! Listing::publiclyVisible()->whereKey($listing->id)->exists()) {
            return false;
        }
        [, $late] = config('trust.reminder_hours');

        return $event->transition === 'late' || $listing->expires_at->gt(now('UTC')->addHours($late));
    }

    private function advertisers(Builder $users, ?int $organization, ?int $owner): iterable
    {
        if ($organization === null) {
            return $owner === null ? [] : $users->whereKey($owner)->cursor();
        }

        return $users->whereIn('id', OrganizationMember::query()->select('user_id')
            ->where('organization_id', $organization)->where('membership_status', OrganizationMember::ACTIVE)
            ->whereHas('organization', fn (Builder $query) => $query->where('status', Organization::ACTIVE)))->cursor();
    }
}

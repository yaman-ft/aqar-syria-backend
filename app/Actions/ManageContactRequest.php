<?php

namespace App\Actions;

use App\Enums\ContactRequestStatus;
use App\Models\ContactRequest;
use App\Models\Listing;
use App\Models\User;
use App\Policies\ContactRequestPolicy;
use App\Policies\ListingPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageContactRequest
{
    public function __construct(private LockContactListing $lock, private ContactRequestPolicy $policy) {}

    public function create(User $actor, int $listingId, string $message): ContactRequest
    {
        return DB::transaction(function () use ($actor, $listingId, $message): ContactRequest {
            $this->lock->execute($listingId);
            $seeker = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($seeker)->authorize('seeker', ContactRequest::class);
            $listing = Listing::query()->publiclyVisible()->findOrFail($listingId);

            abort_if((int) $listing->created_by === $seeker->id
                || app(ListingPolicy::class)->visibleTo($seeker)->whereKey($listingId)->exists(), 403, 'You cannot contact your own listing.');

            $previous = ContactRequest::query()->where('listing_id', $listingId)->where('seeker_id', $seeker->id)->latest('id')->first();
            abort_if($previous && ($previous->status !== ContactRequestStatus::Closed || $previous->decision === 'pending'), 409, 'An open contact request already exists.');
            $delay = max(0, config('contact_requests.reopen_delay_seconds'));
            abort_if($previous && $delay > 0 && $previous->updated_at->addSeconds($delay)->isFuture(), 409, 'Wait before opening another request.');

            $contact = new ContactRequest;
            $contact->forceFill([
                'listing_id' => $listingId,
                'seeker_id' => $seeker->id,
                'recipient_user_id' => $listing->organization_id === null ? $listing->created_by : null,
                'organization_id' => $listing->organization_id,
                'message' => $message,
                'decision' => 'pending',
                'contact_method' => 'email',
                'shared_contact' => $seeker->email,
                'consented_at' => now(),
                'status' => ContactRequestStatus::New,
            ])->save();
            $contact->statusChanges()->create(['actor_id' => $seeker->id, 'to_status' => ContactRequestStatus::New->value]);

            RecordMarketplaceNotification::record('contact', $contact->id, 'created');
            RecordMarketplaceNotification::record('contact', $contact->id, 'sent', recipientUserId: $seeker->id);

            return $contact;
        }, attempts: 3);
    }

    public function decide(User $actor, int $id, string $decision): ContactRequest
    {
        return $this->mutate($actor, $id, function (ContactRequest $contact) use ($actor, $decision): void {
            $expected = $decision === 'revoked' ? 'approved' : 'pending';
            abort_unless($contact->decision === $expected, 409, 'That contact decision is unavailable.');

            $fields = ['decision' => $decision];
            if ($decision === 'revoked') {
                $fields += ['revoked_at' => now(), 'approved_whatsapp' => null];
            } else {
                $fields += ['decided_at' => now(), 'decided_by' => $actor->id];
            }
            if ($decision === 'approved') {
                $listing = Listing::publiclyVisible()->findOrFail($contact->listing_id);
                $number = preg_replace('/[ ()-]/', '', (string) $listing->contact_whatsapp);
                if (! preg_match('/^\+[1-9][0-9]{7,14}$/D', $number)) {
                    throw ValidationException::withMessages([
                        'decision' => 'The listing needs an international WhatsApp number.',
                    ]);
                }
                $fields['approved_whatsapp'] = substr($number, 1);
            }
            $contact->forceFill($fields)->save();
            RecordMarketplaceNotification::record('contact', $contact->id, $decision);
            RecordMarketplaceNotification::record('contact', $contact->id, $decision.'_confirmed', recipientUserId: $actor->id);
        });
    }

    public function changeStatus(User $actor, int $id, ContactRequestStatus $status): ContactRequest
    {
        return $this->mutate($actor, $id, function (ContactRequest $contact) use ($actor, $status): void {
            $previous = $contact->status;
            abort_unless($previous->allows($status), 409, 'That status transition is unavailable.');
            $contact->forceFill(['status' => $status])->save();
            $contact->statusChanges()->create(['actor_id' => $actor->id, 'from_status' => $previous->value, 'to_status' => $status->value]);
            RecordMarketplaceNotification::record('contact', $contact->id, $status->value);
        });
    }

    public function addNote(User $actor, int $id, string $note): ContactRequest
    {
        return $this->mutate($actor, $id, function (ContactRequest $contact) use ($actor, $note): void {
            abort_if($contact->notes()->count() >= 50, 409, 'The note limit has been reached.');
            $contact->notes()->create(['actor_id' => $actor->id, 'body' => $note]);
        });
    }

    private function mutate(User $actor, int $id, \Closure $update): ContactRequest
    {
        return DB::transaction(function () use ($actor, $id, $update): ContactRequest {
            $contact = $this->policy->advertiserRequests($actor)->findOrFail($id);
            $this->lock->execute($contact->listing_id);
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            $contact = $this->policy->advertiserRequests($user)->lockForUpdate()->findOrFail($id);
            $update($contact);

            return $contact->load(['notes' => fn ($query) => $query->orderBy('id'), 'statusChanges' => fn ($query) => $query->orderBy('id')]);
        }, attempts: 3);
    }
}

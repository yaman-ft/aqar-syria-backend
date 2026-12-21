<?php

namespace App\Actions;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Enums\ListingStatus;
use App\Enums\PropertyAvailability;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\ListingRenewal;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\User;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageListing
{
    private const EDITABLE_FIELDS = [
        'title', 'description', 'purpose', 'advertiser_relationship', 'price', 'currency_id',
        'is_negotiable', 'rental_period', 'security_deposit', 'payment_method', 'contact_phone', 'contact_whatsapp',
    ];

    public function create(User $actor, array $data): Listing
    {
        return DB::transaction(function () use ($actor, $data): Listing {
            $property = Property::findOrFail($data['property_id'])->lockForMutation();
            Gate::forUser($actor->fresh())->authorize('create', [Listing::class, $property]);
            abort_if($property->organization_id === null && (string) $property->owner_user_id !== (string) $actor->id, 409);

            $listing = new Listing;
            $listing->forceFill([
                ...Arr::only($data, self::EDITABLE_FIELDS),
                'property_id' => $property->id,
                'organization_id' => $property->organization_id,
                'created_by' => $actor->id,
                'slug' => (Str::limit(Str::slug($data['title']), 130, '') ?: 'listing').'-'.Str::lower((string) Str::ulid()),
            ]);
            $this->validateCurrency($listing);
            $this->transition($listing, ListingStatus::Draft, $actor);

            return $listing->refresh();
        }, attempts: 3);
    }

    public function update(User $actor, Listing $listing, array $data): Listing
    {
        return $this->locked($listing, function (Listing $locked) use ($actor, $data): Listing {
            Gate::forUser($actor->fresh())->authorize('update', $locked);
            $this->requireState($locked, ListingStatus::Draft, ListingStatus::Rejected);
            $oldPrice = $locked->price;
            $oldCurrency = $locked->currency_id;
            $locked->forceFill(Arr::only($data, self::EDITABLE_FIELDS));
            $this->validateCurrency($locked);

            if ($locked->isDirty(['price', 'currency_id'])) {
                DB::table('listing_price_history')->insert([
                    'listing_id' => $locked->id, 'old_price' => $oldPrice, 'new_price' => $locked->price,
                    'old_currency_id' => $oldCurrency, 'new_currency_id' => $locked->currency_id,
                    'changed_by' => $actor->id, 'changed_at' => $this->timestamp(),
                ]);
            }

            return $this->transition($locked, ListingStatus::Draft, $actor);
        });
    }

    public function submit(User $actor, Listing $listing): Listing
    {
        return $this->locked($listing, function (Listing $locked) use ($actor): Listing {
            Gate::forUser($actor->fresh())->authorize('update', $locked);
            $this->requireState($locked, ListingStatus::Draft);
            $this->requireEligibility($locked);
            $locked->submitted_at = Carbon::now('UTC');
            app(SnapshotListingImages::class)->execute($locked);

            return $this->transition($locked, ListingStatus::PendingReview, $actor);
        });
    }

    public function moderate(User $actor, Listing $listing, ListingStatus $decision, string $reason): Listing
    {
        Gate::forUser($actor)->authorize('access-platform-admin');

        return $this->locked($listing, function (Listing $locked) use ($actor, $decision, $reason): Listing {
            Gate::forUser($actor->fresh())->authorize('access-platform-admin');
            $this->requireState($locked, $decision === ListingStatus::Suspended ? ListingStatus::Published : ListingStatus::PendingReview);
            if ($decision === ListingStatus::Published) {
                $this->publish($locked, $actor);
            }
            if ($decision === ListingStatus::Suspended) {
                abort_if($locked->expires_at->lte(Carbon::now('UTC')), 409);
            }
            DB::table('listing_reviews')->insert([
                'listing_id' => $locked->id, 'reviewer_id' => $actor->id,
                'decision' => match ($decision) {
                    ListingStatus::Published => 'approved',
                    ListingStatus::Rejected => 'rejected',
                    ListingStatus::Suspended => 'suspended',
                },
                'reason' => $reason, 'reviewed_at' => $this->timestamp(),
            ]);

            $result = $this->transition($locked, $decision, $actor, $reason);
            RecordMarketplaceNotification::record('listing', $locked->id, match ($decision) {
                ListingStatus::Published => 'approved',
                ListingStatus::Rejected => 'rejected',
                ListingStatus::Suspended => 'suspended',
            }, (string) DB::table('listing_status_history')->where('listing_id', $locked->id)->max('id'));

            return $result;
        });
    }

    public function retire(User $actor, Listing $listing, ListingStatus $state, ?string $reason, bool $delete = false): Listing
    {
        return $this->locked($listing, function (Listing $locked) use ($actor, $state, $reason, $delete): Listing {
            Gate::forUser($actor->fresh())->authorize('manage', $locked);
            abort_if($locked->publication_status === ListingStatus::Closed && $state !== ListingStatus::Closed && ! $delete, 409);
            if ($state === ListingStatus::Closed && $locked->publication_status !== ListingStatus::Closed) {
                $locked->closed_at = Carbon::now('UTC');
                $locked->closed_reason = $reason;
            }
            $this->cancelRenewals($locked);
            $this->transition($locked, $delete && $locked->publication_status === ListingStatus::Closed ? ListingStatus::Closed : $state, $actor, $reason);
            if ($delete) {
                $locked->delete();
            }

            return $locked;
        });
    }

    public function requestRenewal(User $actor, Listing $listing): ListingRenewal
    {
        return $this->locked($listing, function (Listing $locked) use ($actor): ListingRenewal {
            Gate::forUser($actor->fresh())->authorize('update', $locked);
            $this->expireIfDue($locked, Carbon::now('UTC'));
            $this->requireState($locked, ListingStatus::Expired);
            $this->requireEligibility($locked);
            abort_if(ListingRenewal::query()->where('listing_id', $locked->id)->where('status', 'pending')->exists(), 409, 'A renewal is already pending.');

            return ListingRenewal::query()->forceCreate([
                'listing_id' => $locked->id, 'requested_by' => $actor->id, 'status' => 'pending',
                'previous_expires_at' => $locked->expires_at, 'requested_at' => Carbon::now('UTC'),
            ]);
        });
    }

    public function moderateRenewal(User $actor, ListingRenewal $renewal, bool $approve, string $reason): ListingRenewal
    {
        Gate::forUser($actor)->authorize('access-platform-admin');

        return $this->locked($renewal->listing()->firstOrFail(), function (Listing $locked) use ($actor, $renewal, $approve, $reason): ListingRenewal {
            Gate::forUser($actor->fresh())->authorize('access-platform-admin');
            $request = ListingRenewal::query()->where('listing_id', $locked->id)->lockForUpdate()->findOrFail($renewal->id);
            abort_unless($request->status === 'pending', 409, 'The renewal was already resolved.');
            $this->requireState($locked, ListingStatus::Expired);

            if ($approve) {
                $requester = User::find($request->requested_by);
                abort_unless($requester && Gate::forUser($requester)->allows('update', $locked), 409, 'The requester is no longer authorized.');
                $this->publish($locked, $actor);
                $locked->last_renewed_at = $locked->published_at;
                $locked->renewal_count++;
                $this->transition($locked, ListingStatus::Published, $actor, $reason);
            }
            $request->forceFill([
                'status' => $approve ? 'approved' : 'rejected', 'reviewed_by' => $actor->id,
                'reason' => $reason, 'reviewed_at' => Carbon::now('UTC'),
                'new_expires_at' => $approve ? $locked->expires_at : null,
            ])->save();

            RecordMarketplaceNotification::record('listing_renewal', $locked->id, $approve ? 'approved' : 'rejected', (string) $request->id);

            return $request;
        });
    }

    public function assign(User $actor, Listing $listing, string $memberId, bool $assign): void
    {
        $this->locked($listing, function (Listing $locked) use ($actor, $memberId, $assign): void {
            Gate::forUser($actor->fresh())->authorize('manage', $locked);
            abort_if($locked->organization_id === null, 404);
            $member = OrganizationMember::query()->where('organization_id', $locked->organization_id)->findOrFail($memberId);
            $active = DB::table('listing_assignments')->where('listing_id', $locked->id)
                ->where('organization_member_id', $member->id)->whereNull('unassigned_at');
            if (! $assign) {
                $active->update(['unassigned_at' => $this->timestamp()]);

                return;
            }
            abort_unless($member->membership_status === OrganizationMember::ACTIVE
                && RoleAuthorization::allows($member, AuthorizationPermission::UpdateAssignedProperty, AuthorizationRole::CompanyEmployee), 404);
            if (! $active->exists()) {
                DB::table('listing_assignments')->insert([
                    'listing_id' => $locked->id, 'organization_id' => $locked->organization_id,
                    'organization_member_id' => $member->id, 'assigned_by' => $actor->id, 'assigned_at' => $this->timestamp(),
                ]);
            }
        });
    }

    public function expire(int $id, Carbon $now): void
    {
        DB::transaction(function () use ($id, $now): void {
            $listing = Listing::query()->lockForUpdate()->find($id);
            if ($listing !== null) {
                $this->expireIfDue($listing, $now);
            }
        }, attempts: 3);
    }

    public function closeForAvailability(Property $property, User $actor): void
    {
        $purpose = match ($property->availability_status) {
            PropertyAvailability::Sold => 'sale',
            PropertyAvailability::Rented => 'rent',
            default => null,
        };
        if ($purpose === null) {
            return;
        }

        // SaveProperty already holds the tenant and property locks in its transaction.
        $property->listings()->where('purpose', $purpose)->whereIn('publication_status', [
            ListingStatus::PendingReview->value, ListingStatus::Published->value,
            ListingStatus::Expired->value, ListingStatus::Suspended->value,
        ])->lockForUpdate()->eachById(function (Listing $listing) use ($actor): void {
            $reason = 'Physical property availability changed.';
            $listing->closed_at = Carbon::now('UTC');
            $listing->closed_reason = $reason;
            $this->cancelRenewals($listing);
            $this->transition($listing, ListingStatus::Closed, $actor, $reason);
        });
    }

    private function cancelRenewals(Listing $listing): void
    {
        DB::table('listing_renewals')->where('listing_id', $listing->id)->where('status', 'pending')->update([
            'status' => 'cancelled', 'reviewed_at' => $this->timestamp(), 'reason' => 'Listing closed, archived or deleted.',
        ]);
    }

    private function expireIfDue(Listing $listing, Carbon $now): void
    {
        if ($listing->publication_status === ListingStatus::Published && $listing->expires_at !== null && $listing->expires_at->lte($now)) {
            $listing->expired_at = $listing->expires_at;
            $this->transition($listing, ListingStatus::Expired, null, 'Publication deadline reached.');
            RecordMarketplaceNotification::record('listing', $listing->id, 'expired', $listing->expires_at->format('YmdHis.u'));
        }
    }

    private function publish(Listing $listing, User $actor): void
    {
        $this->requireEligibility($listing);
        $now = Carbon::now('UTC');
        $listing->forceFill([
            'published_at' => $now, 'approved_at' => $now, 'approved_by' => $actor->id,
            'expires_at' => $now->copy()->addHours(360), 'expired_at' => null,
        ]);
    }

    private function locked(Listing $listing, Closure $work): mixed
    {
        return DB::transaction(function () use ($listing, $work): mixed {
            // Organization and property locks precede the listing and any renewal lock.
            $property = Property::withTrashed()->findOrFail($listing->property_id);
            if ($property->organization_id !== null) {
                $property->organization()->lockForUpdate()->firstOrFail();
            }
            Property::withTrashed()->lockForUpdate()->findOrFail($property->id);

            return $work(Listing::query()->lockForUpdate()->findOrFail($listing->id));
        }, attempts: 3);
    }

    private function requireState(Listing $listing, ListingStatus ...$states): void
    {
        abort_unless(in_array($listing->publication_status, $states, true), 409, 'This transition is unavailable in the current state.');
    }

    private function requireEligibility(Listing $listing): void
    {
        abort_unless(Listing::query()->eligibleAdvertiser()->whereKey($listing->id)->exists(), 409, 'Property, advertiser or currency is ineligible.');
    }

    private function validateCurrency(Listing $listing): void
    {
        if (! Currency::query()->active()->whereKey($listing->currency_id)->exists()) {
            throw ValidationException::withMessages(['currency_id' => 'Select an active currency.']);
        }
    }

    private function transition(Listing $listing, ListingStatus $to, ?User $actor, ?string $reason = null): Listing
    {
        $from = $listing->publication_status;
        $listing->publication_status = $to;
        $listing->save();
        if ($from !== $to) {
            DB::table('listing_status_history')->insert([
                'listing_id' => $listing->id, 'old_status' => $from?->value, 'new_status' => $to->value,
                'reason' => $reason, 'changed_by' => $actor?->id, 'changed_at' => $this->timestamp(),
            ]);
        }

        return $listing;
    }

    private function timestamp(): string
    {
        return Carbon::now('UTC')->format('Y-m-d H:i:s.u');
    }
}

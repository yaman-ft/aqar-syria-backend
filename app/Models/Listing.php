<?php

namespace App\Models;

use App\Enums\ListingStatus;
use App\Enums\PropertyAvailability;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Listing extends Model
{
    use SoftDeletes;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'publication_status' => ListingStatus::class,
            'price' => 'decimal:2',
            'security_deposit' => 'decimal:2',
            'is_negotiable' => 'boolean',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'last_renewed_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function reviewedImages(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'listing_media')->managedImages()
            ->whereColumn('media.property_id', 'listing_media.property_id')
            ->withPivot(['alt_text', 'is_cover', 'sort_order'])
            ->orderByPivot('sort_order')->orderBy('media.id');
    }

    public function reviewedCoverImages(): BelongsToMany
    {
        return $this->reviewedImages()->wherePivot('is_cover', true);
    }

    #[Scope]
    protected function eligibleAdvertiser(Builder $query): void
    {
        $query->whereHas('creator', fn (Builder $user) => $user->where('status', User::ACTIVE)->whereNotNull('email_verified_at'))
            ->whereHas('currency', fn (Builder $currency) => $currency->active())
            ->whereHas('property', fn (Builder $property) => $property
                ->where('availability_status', PropertyAvailability::Available->value)
                ->where('legacy_company_unmapped', false)
                ->where(fn (Builder $owner) => $owner
                    ->where(fn (Builder $personal) => $personal->whereNull('listings.organization_id')
                        ->whereNull('properties.organization_id')->whereNull('properties.company_id')
                        ->whereColumn('properties.owner_user_id', 'listings.created_by'))
                    ->orWhereColumn('properties.organization_id', 'listings.organization_id')))
            ->where(fn (Builder $advertiser) => $advertiser->whereNull('organization_id')
                ->orWhereHas('organization', fn (Builder $organization) => $organization->where('status', Organization::ACTIVE)
                    ->whereHas('memberships', fn (Builder $membership) => $membership
                        ->where('membership_status', OrganizationMember::ACTIVE)
                        ->whereColumn('organization_members.user_id', 'listings.created_by'))));
    }

    #[Scope]
    protected function publiclyVisible(Builder $query): void
    {
        $query->eligibleAdvertiser()
            ->where('publication_status', ListingStatus::Published->value)
            ->where('expires_at', '>', Carbon::now('UTC')->format('Y-m-d H:i:s.u'));
    }
}

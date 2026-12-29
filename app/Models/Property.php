<?php

namespace App\Models;

use App\Enums\LocationType;
use App\Enums\PropertyAvailability;
use App\Enums\PropertyLocationVisibility;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'description', 'price', 'area', 'rooms', 'age', 'type', 'location'])]
class Property extends Model
{
    public const PUBLIC_DIAGNOSTIC_RELATIONS = ['address.country', 'address.parent.parent.parent'];

    public const PUBLIC_CENTER_RELATIONS = ['trustedPublicCenter', 'publicCenterDistrict.trustedCityCenter'];

    /** @use HasFactory<PropertyFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $hidden = ['location', 'private_address', 'private_latitude', 'private_longitude'];

    public function lockForMutation(): self
    {
        // Membership writers take the organization lock before changing scoped access.
        if ($this->organization_id !== null) {
            Organization::query()->lockForUpdate()->findOrFail($this->organization_id);
        }

        return self::query()->lockForUpdate()->findOrFail($this->id);
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'area' => 'float',
            'location' => 'array',
            'is_featured' => 'boolean',
            'ai_estimated_price' => 'decimal:2',
            'total_area' => 'decimal:2',
            'net_area' => 'decimal:2',
            'private_latitude' => 'decimal:6',
            'private_longitude' => 'decimal:6',
            'public_latitude' => 'decimal:2',
            'public_longitude' => 'decimal:2',
            'availability_status' => PropertyAvailability::class,
            'location_visibility' => PropertyLocationVisibility::class,
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class);
    }

    public function attributeValues(): HasMany
    {
        return $this->hasMany(PropertyAttributeValue::class)->orderBy('id');
    }

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'property_amenities');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationMember::class, 'property_assignments')->withTimestamps();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id', 'uuid');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function trustedPublicCenter(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->trustedCenter()
            ->whereIn('location_type', [LocationType::District->value, LocationType::City->value]);
    }

    public function publicCenterDistrict(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->publicReference()
            ->where('location_type', LocationType::District->value)
            ->where('requires_client_confirmation', false);
    }

    public function publicCoordinates(): array
    {
        if ($this->location_visibility !== PropertyLocationVisibility::Approximate) {
            return [];
        }

        $center = $this->trustedPublicCenter ?? $this->publicCenterDistrict?->trustedCityCenter;
        if ($center === null || ($this->private_latitude !== null && $this->private_longitude !== null
            && $center->public_center_latitude == $this->private_latitude
            && $center->public_center_longitude == $this->private_longitude)) {
            return [];
        }

        return [
            'public_latitude' => $center->public_center_latitude,
            'public_longitude' => $center->public_center_longitude,
        ];
    }

    public function publicLocationFailure(): string
    {
        $location = $this->address;
        if ($location === null || $location->location_type === null || $location->country === null) {
            return 'invalid_location_reference';
        }
        if (! in_array($location->location_type, [LocationType::City, LocationType::District], true)) {
            return 'unsupported_location';
        }
        if ($location->requires_client_confirmation || ! $location->country->is_active) {
            return 'unconfirmed_or_inactive_location';
        }

        for ($ancestor = $location; $ancestor !== null; $ancestor = $ancestor->parent) {
            if (! $ancestor->is_active) {
                return 'unconfirmed_or_inactive_location';
            }
            if ($ancestor->location_type === LocationType::Country) {
                break;
            }
        }

        return ($this->trustedPublicCenter ?? $this->publicCenterDistrict?->trustedCityCenter) === null
            ? 'missing_trusted_center'
            : 'private_coordinate_collision';
    }

    public function publicLocationPreview(): array
    {
        $coordinates = $this->publicCoordinates();

        return [
            'public_location_status' => match (true) {
                $this->location_visibility !== PropertyLocationVisibility::Approximate => 'private',
                $coordinates !== [] => 'resolved',
                default => $this->publicLocationFailure(),
            },
            ...$coordinates,
        ];
    }

    public static function constrainListingsToPublicBounds(Builder $listings, array $bounds): Builder
    {
        $inBounds = fn (Builder $center) => $center
            ->whereBetween('public_center_latitude', [$bounds['south'], $bounds['north']])
            ->whereBetween('public_center_longitude', [$bounds['west'], $bounds['east']])
            ->where(fn (Builder $query) => $query->whereNull('p.private_latitude')->orWhereNull('p.private_longitude')
                ->orWhereColumn('public_center_latitude', '<>', 'p.private_latitude')
                ->orWhereColumn('public_center_longitude', '<>', 'p.private_longitude'));

        return $listings->where('p.location_visibility', PropertyLocationVisibility::Approximate->value)
            ->where(fn (Builder $query) => $query->whereHas('property.trustedPublicCenter', $inBounds)
                ->orWhere(fn (Builder $fallback) => $fallback->whereDoesntHave('property.trustedPublicCenter')
                    ->whereHas('property.publicCenterDistrict.trustedCityCenter', $inBounds)));
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites', 'property_id', 'user_id', 'id', 'uuid')->withTimestamps();
    }
}

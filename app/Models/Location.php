<?php

namespace App\Models;

use App\Enums\LocationType;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends ReferenceEntry
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'governorate', 'city', 'district', 'code', 'name_ar', 'name_en', 'sort_order', 'is_active',
        'country_id', 'parent_id', 'parent_location_type', 'location_type', 'requires_client_confirmation',
    ];

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'location_type' => LocationType::class,
            'requires_client_confirmation' => 'boolean',
            'public_center_latitude' => 'decimal:2',
            'public_center_longitude' => 'decimal:2',
        ];
    }

    #[Scope]
    protected function publicReference(Builder $query): void
    {
        $query->active()
            ->whereNotNull('location_type')
            ->whereHas('country', fn (Builder $country) => $country->active());

        foreach (['parent', 'parent.parent', 'parent.parent.parent', 'parent.parent.parent.parent'] as $ancestors) {
            $query->whereDoesntHave($ancestors, fn (Builder $ancestor) => $ancestor->where('is_active', false));
        }
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function trustedCityCenter(): BelongsTo
    {
        return $this->parent()->trustedCenter()->where('location_type', LocationType::City->value);
    }

    #[Scope]
    protected function trustedCenter(Builder $query): void
    {
        $query->publicReference()->where('requires_client_confirmation', false)
            ->whereBetween('public_center_latitude', [-90, 90])
            ->whereBetween('public_center_longitude', [-180, 180]);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }
}

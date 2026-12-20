<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PropertyPreference extends Model
{
    protected $fillable = ['name', 'purpose', 'property_type_id', 'currency_id', 'min_price', 'max_price', 'min_area', 'max_area', 'move_in_date', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_default' => 'boolean', 'min_price' => 'decimal:2', 'max_price' => 'decimal:2', 'min_area' => 'decimal:2', 'max_area' => 'decimal:2'];
    }

    public const CRITERIA_RELATIONS = ['locations', 'amenities', 'attributes.options'];

    public function criteria(): array
    {
        return [
            'location_ids' => $this->locations->modelKeys(),
            'amenities' => $this->amenities->map(fn ($amenity) => ['amenity_id' => $amenity->id, 'importance' => $amenity->pivot->importance])->all(),
            'attributes' => $this->getRelation('attributes')->map(fn ($item) => $item->criterion())->all(),
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'preference_locations');
    }

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'preference_amenities')->withPivot('importance');
    }

    public function attributes(): HasMany
    {
        return $this->hasMany(PreferenceAttribute::class);
    }
}

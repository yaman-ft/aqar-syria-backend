<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingFavorite extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'listing_id'];

    public function publicListing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id')->publiclyVisible()
            ->with(['property.trustedPublicCenter', 'property.publicCenterDistrict.trustedCityCenter', 'reviewedImages']);
    }
}

<?php

namespace App\Actions;

use App\Models\Listing;
use App\Models\Organization;
use App\Models\Property;

class LockContactListing
{
    // Call inside a transaction. Membership and listing writers use this lock order.
    public function execute(int $listingId): Listing
    {
        $listing = Listing::withTrashed()->findOrFail($listingId);
        if ($listing->organization_id !== null) {
            Organization::query()->lockForUpdate()->findOrFail($listing->organization_id);
        }
        Property::withTrashed()->lockForUpdate()->findOrFail($listing->property_id);

        return Listing::withTrashed()->lockForUpdate()->findOrFail($listingId);
    }
}

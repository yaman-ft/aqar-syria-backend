<?php

namespace App\Actions;

use App\Models\Listing;
use App\Models\ListingFavorite;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SaveListingFavorite
{
    public function __construct(private LockContactListing $lock) {}

    public function execute(User $user, int $listingId): ListingFavorite
    {
        return DB::transaction(function () use ($user, $listingId): ListingFavorite {
            $this->lock->execute($listingId);
            Gate::forUser($user->fresh() ?? abort(403))->authorize('manage', ListingFavorite::class);
            Listing::query()->publiclyVisible()->findOrFail($listingId);

            return ListingFavorite::query()->firstOrCreate(['user_id' => $user->id, 'listing_id' => $listingId])
                ->load('publicListing');
        }, attempts: 3);
    }
}

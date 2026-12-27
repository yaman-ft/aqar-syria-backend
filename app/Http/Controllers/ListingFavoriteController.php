<?php

namespace App\Http\Controllers;

use App\Actions\SaveListingFavorite;
use App\Http\Requests\ContactRequestInput;
use App\Http\Resources\ListingFavoriteResource;
use App\Models\ListingFavorite;

class ListingFavoriteController
{
    public function index(ContactRequestInput $request)
    {
        $favorites = ListingFavorite::query()->where('user_id', $request->user()->id)
            ->with('publicListing')->latest('id')
            ->simplePaginate((int) $request->validated('per_page', 20), page: (int) $request->validated('page', 1));

        return ListingFavoriteResource::collection($favorites->withQueryString());
    }

    public function status(ContactRequestInput $request): array
    {
        $saved = ListingFavorite::query()->where('user_id', $request->user()->id)
            ->whereIn('listing_id', $request->validated('listing_ids'))->pluck('listing_id');

        return ['data' => ['saved_listing_ids' => $saved]];
    }

    public function store(ContactRequestInput $request, int $listing, SaveListingFavorite $action)
    {
        return (new ListingFavoriteResource($action->execute($request->user(), $listing)))->response()->setStatusCode(200);
    }

    public function destroy(ContactRequestInput $request, int $listing)
    {
        ListingFavorite::query()->where('user_id', $request->user()->id)->where('listing_id', $listing)->delete();

        return response()->noContent();
    }
}

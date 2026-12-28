<?php

namespace App\Http\Controllers;

use App\Actions\ListingSearch;
use App\Http\Requests\SearchListingsRequest;
use App\Http\Resources\ListingImageResource;
use App\Http\Resources\PublicListingResource;
use App\Http\Resources\PublicPropertyResource;
use App\Models\Listing;
use Illuminate\Http\JsonResponse;

class PublicListingController extends Controller
{
    public function index(SearchListingsRequest $request, ListingSearch $search): JsonResponse
    {
        $filters = $request->validated();
        $query = $search->order($search->query($filters), $filters['sort'] ?? 'newest');
        $page = $query->with(['property.trustedPublicCenter', 'property.publicCenterDistrict.trustedCityCenter', 'reviewedImages'])->simplePaginate((int) ($filters['per_page'] ?? 20), page: (int) ($filters['page'] ?? 1))->withQueryString();
        $page->setCollection($page->getCollection()->filter(fn ($listing) => $listing->property !== null)->values());

        return PublicListingResource::collection($page)->response()->header('Cache-Control', 'no-store');
    }

    public function map(SearchListingsRequest $request, ListingSearch $search): JsonResponse
    {
        $filters = $request->validated();
        $limit = $filters['limit'] ?? 100;
        $query = $search->order($search->query($filters), $filters['sort'] ?? 'newest');
        $inBounds = fn ($center) => $center
            ->whereBetween('public_center_latitude', [$filters['south'], $filters['north']])
            ->whereBetween('public_center_longitude', [$filters['west'], $filters['east']])
            ->where(fn ($q) => $q->whereNull('p.private_latitude')->orWhereNull('p.private_longitude')
                ->orWhereColumn('public_center_latitude', '<>', 'p.private_latitude')->orWhereColumn('public_center_longitude', '<>', 'p.private_longitude'));
        $rows = $query->where('p.location_visibility', 'approximate')
            ->where(fn ($query) => $query->whereHas('property.trustedPublicCenter', $inBounds)
                ->orWhere(fn ($fallback) => $fallback->whereDoesntHave('property.trustedPublicCenter')
                    ->whereHas('property.publicCenterDistrict.trustedCityCenter', $inBounds)))
            ->with(['property.trustedPublicCenter', 'property.publicCenterDistrict.trustedCityCenter', 'reviewedCoverImages'])->limit($limit + 1)->get();
        $markers = [];
        foreach ($rows->take($limit) as $listing) {
            $coords = $listing->property ? PublicPropertyResource::locationFields($listing->property) : [];
            if ($coords && $coords['public_latitude'] >= $filters['south'] && $coords['public_latitude'] <= $filters['north']
                && $coords['public_longitude'] >= $filters['west'] && $coords['public_longitude'] <= $filters['east']) {
                $cover = $listing->reviewedCoverImages->first();
                $markers[] = [...$listing->only(['id', 'slug', 'price', 'currency_id', 'purpose', 'rental_period']),
                    'property_type_id' => $listing->property->property_type_id,
                    'cover_image' => $cover === null ? null : new ListingImageResource($cover, $listing->slug),
                    ...$coords];
            }
        }

        return response()->json(['data' => $markers, 'meta' => ['limit' => (int) $limit, 'truncated' => $rows->count() > $limit]])->header('Cache-Control', 'no-store');
    }

    public function show(string $slug): JsonResponse
    {
        $listing = Listing::query()->publiclyVisible()->with(['property.trustedPublicCenter', 'property.publicCenterDistrict.trustedCityCenter', 'reviewedImages'])->where('slug', $slug)->firstOrFail();
        abort_if($listing->property === null, 404);

        return PublicListingResource::make($listing)->response()->header('Cache-Control', 'no-store');
    }
}

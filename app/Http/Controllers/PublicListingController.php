<?php

namespace App\Http\Controllers;

use App\Enums\ListingPurpose;
use App\Http\Resources\PublicListingResource;
use App\Models\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PublicListingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'purpose' => ['sometimes', Rule::enum(ListingPurpose::class)],
            'location_id' => ['sometimes', 'uuid'],
            'currency_id' => ['sometimes', 'integer', 'min:1', 'max:999999999999999999'],
            'page' => ['sometimes', 'integer', 'between:1,10000'],
        ]);
        $query = Listing::query()->publiclyVisible()->with(['property.trustedPublicCenter', 'reviewedImages']);
        foreach (['purpose', 'currency_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['location_id'])) {
            $query->whereRelation('property', 'location_id', $filters['location_id']);
        }

        $page = $query->latest('published_at')->latest('id')->simplePaginate(20);
        $page->setCollection($page->getCollection()->filter(fn (Listing $listing) => $listing->property !== null)->values());

        return PublicListingResource::collection($page)
            ->response()->header('Cache-Control', 'no-store');
    }

    public function show(string $slug): JsonResponse
    {
        $listing = Listing::query()->publiclyVisible()->with(['property.trustedPublicCenter', 'reviewedImages'])->where('slug', $slug)->firstOrFail();
        abort_if($listing->property === null, 404);

        return PublicListingResource::make($listing)->response()->header('Cache-Control', 'no-store');
    }
}

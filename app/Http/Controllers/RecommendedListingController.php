<?php

namespace App\Http\Controllers;

use App\Actions\MatchListings;
use App\Http\Requests\RecommendedListingsRequest;
use App\Http\Resources\RecommendedListingResource;
use Illuminate\Http\Resources\Json\JsonResource;

class RecommendedListingController
{
    public function __invoke(RecommendedListingsRequest $request, MatchListings $matching)
    {
        $params = $request->validated();
        $profiles = $request->user()->preferences()->where('is_active', true);
        $profile = isset($params['preference_id']) ? $profiles->findOrFail($params['preference_id']) : $profiles->where('is_default', true)->firstOrFail();
        [$page,$labels,$total] = $matching->results($profile, $params);
        $page->setCollection($page->getCollection()->filter(fn ($listing) => $listing->property !== null)->values()
            ->map(fn ($listing) => (new RecommendedListingResource($listing, $profile->id, $labels, $total))->resolve($request)));

        return JsonResource::collection($page);
    }
}

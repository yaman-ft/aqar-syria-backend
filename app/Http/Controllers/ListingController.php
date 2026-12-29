<?php

namespace App\Http\Controllers;

use App\Actions\ManageListing;
use App\Enums\ListingStatus;
use App\Http\Requests\ListingReasonRequest;
use App\Http\Requests\SaveListingRequest;
use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Models\ListingRenewal;
use App\Models\Property;
use App\Policies\ListingPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ListingController extends Controller
{
    public function index(Request $request, ListingPolicy $policy): JsonResponse
    {
        return ListingResource::collection($policy->visibleTo($request->user())->latest('id')->simplePaginate(20, ['*'], 'page', $this->page($request)))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function adminIndex(Request $request): JsonResponse
    {
        Gate::authorize('access-platform-admin');

        return ListingResource::collection(Listing::query()->latest('id')->simplePaginate(20, ['*'], 'page', $this->page($request)))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function adminRenewals(Request $request): JsonResponse
    {
        Gate::authorize('access-platform-admin');

        return response()->json(ListingRenewal::query()->where('status', 'pending')->latest('id')->simplePaginate(20, ['*'], 'page', $this->page($request)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(SaveListingRequest $request, ManageListing $action): JsonResponse
    {
        return $this->resource($action->create($request->user(), $request->validated()), 201);
    }

    public function show(Listing $listing): JsonResponse
    {
        Gate::authorize('update', $listing);

        return $this->resource($listing->load(['property' => fn ($query) => $query
            ->with([...Property::PUBLIC_CENTER_RELATIONS, ...Property::PUBLIC_DIAGNOSTIC_RELATIONS])]));
    }

    public function update(SaveListingRequest $request, Listing $listing, ManageListing $action): JsonResponse
    {
        return $this->resource($action->update($request->user(), $listing, $request->validated()));
    }

    public function destroy(Request $request, Listing $listing, ManageListing $action): Response
    {
        $action->retire($request->user(), $listing, ListingStatus::Archived, 'Listing deleted.', delete: true);

        return response()->noContent();
    }

    public function submit(Request $request, Listing $listing, ManageListing $action): JsonResponse
    {
        return $this->resource($action->submit($request->user(), $listing));
    }

    public function review(ListingReasonRequest $request, string $listing, string $decision, ManageListing $action): JsonResponse
    {
        $state = match ($decision) {
            'approve' => ListingStatus::Published,
            'reject' => ListingStatus::Rejected,
            'suspend' => ListingStatus::Suspended,
        };

        return $this->resource($action->moderate($request->user(), Listing::findOrFail($listing), $state, $request->validated('reason')));
    }

    public function retire(ListingReasonRequest $request, Listing $listing, string $decision, ManageListing $action): JsonResponse
    {
        $state = $decision === 'close' ? ListingStatus::Closed : ListingStatus::Archived;

        return $this->resource($action->retire($request->user(), $listing, $state, $request->validated('reason')));
    }

    public function renew(Request $request, Listing $listing, ManageListing $action): JsonResponse
    {
        return response()->json(['data' => $action->requestRenewal($request->user(), $listing)], 201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function reviewRenewal(ListingReasonRequest $request, string $renewal, string $decision, ManageListing $action): JsonResponse
    {
        return response()->json(['data' => $action->moderateRenewal($request->user(), ListingRenewal::findOrFail($renewal), $decision === 'approve', $request->validated('reason'))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request, Listing $listing, string $kind = 'status'): JsonResponse
    {
        if (Gate::denies('access-platform-admin')) {
            Gate::authorize('update', $listing);
        }
        $table = match ($kind) {
            'status' => 'listing_status_history',
            'prices' => 'listing_price_history',
            'reviews' => 'listing_reviews',
            'renewals' => 'listing_renewals',
            'assignments' => 'listing_assignments',
        };

        return response()->json(DB::table($table)->where('listing_id', $listing->id)->latest('id')->simplePaginate(20, ['*'], 'page', $this->page($request)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function assignment(Request $request, Listing $listing, string $membership, ManageListing $action): Response
    {
        $action->assign($request->user(), $listing, $membership, $request->isMethod('PUT'));

        return response()->noContent();
    }

    private function resource(Listing $listing, int $status = 200): JsonResponse
    {
        return ListingResource::make($listing)->response()->setStatusCode($status)->header('Cache-Control', 'private, no-store');
    }

    private function page(Request $request): int
    {
        return (int) ($request->validate(['page' => ['sometimes', 'integer', 'between:1,10000']])['page'] ?? 1);
    }
}

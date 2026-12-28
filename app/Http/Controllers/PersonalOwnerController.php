<?php

namespace App\Http\Controllers;

use App\Actions\SaveProperty;
use App\Actions\ValidatePropertyBoundary;
use App\Enums\ContactRequestStatus;
use App\Enums\ListingStatus;
use App\Enums\PropertyAvailability;
use App\Http\Resources\AdvertiserContactRequestResource;
use App\Http\Resources\ListingImageResource;
use App\Http\Resources\ListingResource;
use App\Http\Resources\LocationResource;
use App\Http\Resources\ManagedPropertyResource;
use App\Http\Resources\PublicPropertyResource;
use App\Http\Resources\VerificationResource;
use App\Models\Listing;
use App\Models\ListingRenewal;
use App\Models\Location;
use App\Models\Media;
use App\Models\Property;
use App\Models\VerificationRequest;
use App\Policies\ContactRequestPolicy;
use App\Policies\ListingPolicy;
use App\Policies\PropertyPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PersonalOwnerController
{
    private function listings(Request $request): Builder
    {
        Gate::authorize('viewAny', Property::class);

        return app(ListingPolicy::class)->visibleTo($request->user())->whereNull('organization_id');
    }

    private function contacts(Request $request): Builder
    {
        Gate::authorize('viewAny', Property::class);

        return app(ContactRequestPolicy::class)->advertiserRequests($request->user())->whereNull('organization_id');
    }

    private function renewals(Request $request): Builder
    {
        return ListingRenewal::query()->whereIn('listing_id', $this->listings($request)->select('id'));
    }

    public function overview(Request $request)
    {
        $listings = $this->listings($request);
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $expired = fn (Builder $query) => $query->where('publication_status', 'expired')
            ->orWhere(fn (Builder $stale) => $stale->where('publication_status', 'published')->where('expires_at', '<=', $now));

        return response()->json(['data' => [
            'properties' => app(PropertyPolicy::class)->visibleProperties($request->user(), null)->count(),
            'published' => (clone $listings)->whereIn('id', $this->publicListings())->count(),
            'pending_review' => (clone $listings)->where('publication_status', 'pending_review')->count(),
            'expired' => (clone $listings)->where($expired)->count(),
            'pending_renewals' => $this->renewals($request)->where('status', 'pending')->count(),
            'status_distribution' => (object) (clone $listings)->selectRaw('publication_status, count(*) as amount')
                ->groupBy('publication_status')->get()->mapWithKeys(fn (Listing $listing) => [$listing->publication_status->value => (int) $listing->amount])->all(),
            'new_contacts' => $this->contacts($request)->where('status', 'new')->count(),
            'recent' => ListingResource::collection((clone $listings)->latest('updated_at')->latest('id')->limit(5)->get()),
            'attention' => ListingResource::collection((clone $listings)->where(fn (Builder $query) => $query->whereIn('publication_status', ['draft', 'rejected'])->orWhere($expired))
                ->latest('updated_at')->latest('id')->limit(5)->get()),
        ]]);
    }

    public function propertyIndex(Request $request)
    {
        $filters = $request->validate([
            'availability_status' => [Rule::enum(PropertyAvailability::class)],
            'property_type_id' => ['integer', 'min:1'],
            'governorate_id' => ['uuid'],
            'page' => ['integer', 'between:1,10000'],
        ]);
        $properties = app(PropertyPolicy::class)->visibleProperties($request->user(), null)
            ->select(['id', 'property_type_id', 'location_id', 'availability_status', 'total_area'])
            ->addSelect([
                'cover_id' => Media::query()->managedImages()->select('id')->whereColumn('property_id', 'properties.id')->where('is_cover', true)->limit(1),
                'verification_status' => VerificationRequest::query()->select('status')->whereColumn('property_id', 'properties.id')->latest('id')->limit(1),
            ])->with('address');
        foreach (['availability_status', 'property_type_id'] as $field) {
            if (isset($filters[$field])) {
                $properties->where($field, $filters[$field]);
            }
        }
        if (isset($filters['governorate_id'])) {
            $id = strtolower($filters['governorate_id']);
            $locations = Location::publicReference()->select('locations.id')->where(function (Builder $query) use ($id): void {
                $query->whereKey($id)->orWhere('parent_id', $id);
                foreach (['parent', 'parent.parent'] as $ancestor) {
                    $query->orWhereHas($ancestor, fn (Builder $parent) => $parent->where('parent_id', $id));
                }
            });
            $properties->whereIn('location_id', $locations);
        }

        return $properties->orderByRaw('created_at DESC NULLS LAST')->orderByDesc('id')->simplePaginate(15)->withQueryString()
            ->through(fn (Property $property) => [
                ...$property->only(['id', 'property_type_id', 'location_id', 'availability_status', 'total_area', 'cover_id', 'verification_status']),
                'location' => $property->address?->location_type ? new LocationResource($property->address) : null,
            ]);
    }

    public function propertyShow(Request $request, string $property)
    {
        $record = app(PropertyPolicy::class)->visibleProperties($request->user(), null)
            ->with([...SaveProperty::RELATIONS, 'address.parent.parent.parent', ...Property::PUBLIC_CENTER_RELATIONS])
            ->findOrFail($property);
        $trail = [];
        for ($location = $record->address; $location && count($trail) < 4; $location = $location->parent) {
            if ($location->location_type !== null) {
                $trail[] = new LocationResource($location);
            }
        }

        return response()->json(['data' => [
            ...(new ManagedPropertyResource($record))->resolve($request),
            ...PublicPropertyResource::locationFields($record),
            'location_trail' => array_reverse($trail),
            'media_limits' => [
                'max_images' => config('property-media.max_images'),
                'max_batch_files' => (int) ini_get('max_file_uploads'),
                'max_kibibytes' => $this->mediaFileKibibytes(),
                'max_request_bytes' => max(0, ini_parse_quantity((string) ini_get('post_max_size'))),
                'processing_available' => function_exists('imagewebp') && function_exists('exif_read_data') && (bool) (imagetypes() & IMG_WEBP),
            ],
        ]]);
    }

    private function mediaFileKibibytes(): int
    {
        $appLimit = (int) config('property-media.max_kilobytes');
        $phpLimit = ini_parse_quantity((string) ini_get('upload_max_filesize'));

        return $phpLimit > 0 ? min($appLimit, intdiv($phpLimit, 1024)) : $appLimit;
    }

    public function boundary(Request $request, string $location)
    {
        Gate::authorize('viewAny', Property::class);

        return response()->json(['data' => app(ValidatePropertyBoundary::class)
            ->geometry(Location::publicReference()->findOrFail($location))]);
    }

    public function listingShow(Request $request, string $listing)
    {
        $record = $this->listingDetails($request)->findOrFail($listing);
        $usesSnapshot = $record->publication_status !== ListingStatus::Draft
            && ($record->submitted_at !== null || $record->published_at !== null);
        $images = $usesSnapshot ? $record->reviewedImages()->get() : collect();

        return response()->json(['data' => [
            ...(new ListingResource($record))->resolve($request),
            'uses_media_snapshot' => $usesSnapshot,
            'reviewed_images' => $images->map(fn (Media $image) => (new ListingImageResource($image, $record->slug))->resolve($request)),
        ]]);
    }

    private function listingDetails(Request $request): Builder
    {
        $publicListings = $this->publicListings();

        return $this->listings($request)->select('listings.*')
            ->selectRaw('case when listings.id in ('.$publicListings->toSql().') then 1 else 0 end as publicly_visible', $publicListings->getBindings())
            ->addSelect([
                'cover_id' => Media::query()->managedImages()->select('media.id')
                    ->join('listing_media', 'media.id', '=', 'listing_media.media_id')
                    ->whereColumn('media.property_id', 'listing_media.property_id')
                    ->whereColumn('listing_media.listing_id', 'listings.id')->where('listing_media.is_cover', true)->limit(1),
                'latest_review' => DB::table('listing_reviews')->select('decision')
                    ->whereColumn('listing_id', 'listings.id')->latest('id')->limit(1),
                'latest_renewal' => ListingRenewal::query()->select('status')
                    ->whereColumn('listing_id', 'listings.id')->latest('id')->limit(1),
            ]);
    }

    private function publicListings(): Builder
    {
        return Listing::query()->publiclyVisible()->select('listings.id');
    }

    public function listingIndex(Request $request)
    {
        $filters = $request->validate(['status' => [Rule::enum(ListingStatus::class)], 'page' => ['integer', 'between:1,10000']]);

        return ListingResource::collection($this->listingDetails($request)
            ->when($filters['status'] ?? null, function (Builder $query, string $status): void {
                match ($status) {
                    'published' => $query->whereIn('id', $this->publicListings()),
                    'expired' => $query->where(fn (Builder $expired) => $expired->where('publication_status', 'expired')
                        ->orWhere(fn (Builder $stale) => $stale->where('publication_status', 'published')
                            ->where('expires_at', '<=', now('UTC')->format('Y-m-d H:i:s.u')))),
                    default => $query->where('publication_status', $status),
                };
            })
            ->latest('id')->simplePaginate(20)->withQueryString());
    }

    public function renewalIndex(Request $request)
    {
        $filters = $request->validate(['status' => [Rule::in(['pending', 'approved', 'rejected', 'cancelled'])], 'page' => ['integer', 'between:1,10000']]);

        return $this->renewals($request)->select(['id', 'listing_id', 'status', 'requested_at', 'reviewed_at', 'reason', 'new_expires_at'])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest('id')->simplePaginate(20);
    }

    public function contactIndex(Request $request)
    {
        $filters = $request->validate(['status' => [Rule::enum(ContactRequestStatus::class)], 'page' => ['integer', 'between:1,10000']]);

        return AdvertiserContactRequestResource::collection($this->contacts($request)
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest('id')->simplePaginate(20)->withQueryString());
    }

    public function contactShow(Request $request, int $contactRequest)
    {
        return new AdvertiserContactRequestResource($this->contacts($request)
            ->with(['notes' => fn ($query) => $query->orderBy('id'), 'statusChanges' => fn ($query) => $query->orderBy('id')])
            ->findOrFail($contactRequest));
    }

    public function propertyVerification(Request $request, string $property)
    {
        app(PropertyPolicy::class)->visibleProperties($request->user(), null)->findOrFail($property);

        $record = VerificationRequest::query()->where('property_id', $property)->where('submitter_id', $request->user()->id)
            ->with('documents')->latest('id')->first();

        return response()->json(['data' => $record ? new VerificationResource($record) : null]);
    }
}

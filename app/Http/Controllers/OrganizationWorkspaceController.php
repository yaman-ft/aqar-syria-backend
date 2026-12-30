<?php

namespace App\Http\Controllers;

use App\Actions\SaveProperty;
use App\Enums\ContactRequestStatus;
use App\Enums\InvitationStatus;
use App\Enums\ListingStatus;
use App\Enums\MembershipStatus;
use App\Enums\PropertyAvailability;
use App\Http\Resources\AdvertiserContactRequestResource;
use App\Http\Resources\ListingResource;
use App\Http\Resources\ManagedPropertyResource;
use App\Http\Resources\VerificationResource;
use App\Models\ListingRenewal;
use App\Models\Organization;
use App\Models\VerificationRequest;
use App\Policies\ContactRequestPolicy;
use App\Policies\ListingPolicy;
use App\Policies\PropertyPolicy;
use App\Policies\TrustPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrganizationWorkspaceController
{
    public function __construct(
        private PropertyPolicy $properties,
        private ListingPolicy $listings,
        private ContactRequestPolicy $contacts,
    ) {}

    public function properties(Request $request, Organization $organization)
    {
        $filters = $this->filters($request, ['availability_status' => ['sometimes', Rule::enum(PropertyAvailability::class)]]);
        $query = $this->properties->visibleProperties($request->user(), $organization);
        if (isset($filters['availability_status'])) {
            $query->where('availability_status', $filters['availability_status']);
        }

        return ManagedPropertyResource::collection($this->page($query->with(SaveProperty::RELATIONS), $filters));
    }

    public function listings(Request $request, Organization $organization)
    {
        $filters = $this->filters($request, ['publication_status' => ['sometimes', Rule::enum(ListingStatus::class)]]);
        $query = $this->listingQuery($request, $organization);
        if (isset($filters['publication_status'])) {
            $query->where('publication_status', $filters['publication_status']);
        }

        return ListingResource::collection($this->page($query, $filters));
    }

    public function renewals(Request $request, Organization $organization)
    {
        $filters = $this->filters($request, ['status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'cancelled'])]]);
        $query = $this->renewalQuery($this->listingQuery($request, $organization));
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $this->page($query, $filters);
    }

    public function contacts(Request $request, Organization $organization)
    {
        Gate::authorize('view', $organization);
        $filters = $this->filters($request, ['status' => ['sometimes', Rule::enum(ContactRequestStatus::class)]]);
        $query = $this->contacts->advertiserRequests($request->user())->where('organization_id', $organization->id);
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return AdvertiserContactRequestResource::collection($this->page($query, $filters));
    }

    public function verifications(Request $request, Organization $organization, TrustPolicy $policy)
    {
        Gate::authorize('view', $organization);
        abort_unless($policy->organization($request->user(), $organization), 404);
        $query = VerificationRequest::whereBelongsTo($organization)
            ->where('submitter_id', $request->user()->id);

        return VerificationResource::collection($this->page($query, $this->filters($request, [])))
            ->additional(['verification_status' => $organization->verification_status]);
    }

    public function dashboard(Request $request, Organization $organization): array
    {
        $listings = $this->listingQuery($request, $organization);
        $properties = $this->properties->visibleProperties($request->user(), $organization);
        $propertyCounts = $properties->selectRaw('availability_status, count(*) as total')->groupBy('availability_status')->pluck('total', 'availability_status');
        $listingCounts = (clone $listings)->selectRaw('publication_status, count(*) as total')->groupBy('publication_status')->pluck('total', 'publication_status');
        $active = (clone $listings)->publiclyVisible();
        $now = now('UTC');
        $pastDue = (clone $listings)->where('publication_status', ListingStatus::Published->value)
            ->where('expires_at', '<=', $now)->count();

        $contacts = $this->contacts->advertiserRequests($request->user())->where('organization_id', $organization->id);

        $personnel = Gate::allows('manageMembers', $organization) ? [
            'active_employees' => $organization->memberships()
                ->where('membership_status', MembershipStatus::Active->value)
                ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'company_employee')->where('guard_name', 'web'))
                ->count(),
            'pending_invitations' => $organization->invitations()
                ->where('status', InvitationStatus::Pending->value)->where('expires_at', '>', $now)->count(),
        ] : [];

        return ['data' => [
            ...$personnel,
            'total_properties' => $propertyCounts->sum(),
            'properties_by_availability' => collect(PropertyAvailability::cases())->mapWithKeys(fn ($status) => [$status->value => (int) $propertyCounts->get($status->value, 0)]),
            'listings_by_status' => collect(ListingStatus::cases())->mapWithKeys(fn ($status) => [$status->value => (int) $listingCounts->get($status->value, 0)]),
            'active_listings' => (clone $active)->count(),
            'effective_expired_listings' => $pastDue + (int) $listingCounts->get(ListingStatus::Expired->value, 0),
            'expiring_listings' => $active->where('expires_at', '<=', $now->copy()->addHours(config('trust.reminder_hours.0')))->count(),
            'pending_renewals' => $this->renewalQuery($listings)->where('status', 'pending')->count(),
            'incoming_contact_requests' => (clone $contacts)->count(),
            'pending_contact_approvals' => $contacts->where('decision', 'pending')->count(),
        ]];
    }

    private function listingQuery(Request $request, Organization $organization): Builder
    {
        Gate::authorize('view', $organization);

        return $this->listings->visibleTo($request->user())->where('organization_id', $organization->id);
    }

    private function renewalQuery(Builder $listings): Builder
    {
        return ListingRenewal::whereIn('listing_id', (clone $listings)->select('listings.id'));
    }

    private function filters(Request $request, array $rules): array
    {
        return $request->validate([
            ...$rules,
            'page' => ['sometimes', 'integer', 'between:1,10000'],
            'per_page' => ['sometimes', 'integer', 'between:1,30'],
        ]);
    }

    private function page(Builder $query, array $filters)
    {
        return $query->latest('id')->paginate($filters['per_page'] ?? 20, page: $filters['page'] ?? 1)->withQueryString();
    }
}

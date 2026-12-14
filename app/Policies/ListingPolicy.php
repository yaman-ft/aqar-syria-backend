<?php

namespace App\Policies;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission as Permission;
use App\Enums\AuthorizationRole as Role;
use App\Models\Listing;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ListingPolicy
{
    public function create(User $user, Property $property): Response
    {
        return Gate::forUser($user)->inspect('delete', $property);
    }

    public function update(User $user, Listing $listing): Response
    {
        return $this->visibleTo($user)->whereKey($listing->id)->exists() ? Response::allow() : Response::denyAsNotFound();
    }

    public function manage(User $user, Listing $listing): Response
    {
        $property = $listing->property;
        if ($property === null || (string) $property->organization_id !== (string) $listing->organization_id) {
            return Response::denyAsNotFound();
        }

        return $this->create($user, $property);
    }

    public function visibleTo(User $user): Builder
    {
        $query = Listing::query();
        if (! $user->isActive() || ! $user->hasVerifiedEmail()) {
            return $query->whereRaw('1 = 0');
        }

        $memberships = OrganizationMember::query()->whereBelongsTo($user)
            ->where('membership_status', OrganizationMember::ACTIVE)
            ->whereHas('organization', fn (Builder $organization) => $organization->where('status', Organization::ACTIVE));
        $managers = RoleAuthorization::whereAllows(clone $memberships, Permission::ManageOrganizationProperties, Role::CompanyAdmin, Role::Developer);
        $employees = RoleAuthorization::whereAllows(clone $memberships, Permission::UpdateAssignedProperty, Role::CompanyEmployee);
        $personal = RoleAuthorization::allows($user, Permission::UpdateOwnProperty, Role::PropertyOwner);

        return $query->whereHas('property', fn (Builder $property) => $property->where('legacy_company_unmapped', false)
            ->where(fn (Builder $tenant) => $tenant->whereColumn('properties.organization_id', 'listings.organization_id')
                ->orWhere(fn (Builder $owner) => $owner->whereNull('listings.organization_id')
                    ->whereNull('properties.organization_id')->whereNull('properties.company_id')
                    ->where('properties.owner_user_id', $user->id))))
            ->where(function (Builder $access) use ($managers, $employees, $personal): void {
                $access->whereIn('organization_id', $managers->select('organization_id'))
                    ->orWhereExists(DB::table('listing_assignments')->selectRaw('1')
                        ->whereColumn('listing_assignments.listing_id', 'listings.id')
                        ->whereNull('unassigned_at')
                        ->whereIn('organization_member_id', $employees->select('id')));
                if ($personal) {
                    $access->orWhereNull('organization_id');
                }
            });
    }
}

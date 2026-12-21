<?php

namespace App\Policies;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission as Permission;
use App\Enums\AuthorizationRole as Role;
use App\Models\ContactRequest;
use App\Models\Listing;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ContactRequestPolicy
{
    public function seeker(User $user): bool
    {
        return $user->isActive() && $user->hasVerifiedEmail()
            && RoleAuthorization::allows($user, Permission::SendContactRequests, Role::PropertySeeker);
    }

    public function advertiserRequests(User $user): Builder
    {
        $requests = ContactRequest::query();
        if (! $user->isActive() || ! $user->hasVerifiedEmail()) {
            return $requests->whereRaw('1 = 0');
        }

        $members = OrganizationMember::query()->whereBelongsTo($user)
            ->where('membership_status', OrganizationMember::ACTIVE)
            ->whereHas('organization', fn (Builder $organization) => $organization->where('status', Organization::ACTIVE));
        $managers = RoleAuthorization::whereAllows(clone $members, Permission::ManageOrganizationProperties, Role::CompanyAdmin, Role::Developer);
        $employees = RoleAuthorization::whereAllows($members, Permission::UpdateAssignedProperty, Role::CompanyEmployee)
            ->whereHas('permissions', fn (Builder $permissions) => $permissions
                ->where('name', Permission::ManageAssignedContactRequests->value)->where('guard_name', Role::GUARD));
        $personal = RoleAuthorization::allows($user, Permission::UpdateOwnProperty, Role::PropertyOwner);

        return $requests->where(function (Builder $query) use ($user, $managers, $employees, $personal): void {
            $query->whereIn('organization_id', $managers->select('organization_id'))
                ->orWhereExists(DB::table('listing_assignments')->selectRaw('1')
                    ->whereColumn('listing_assignments.listing_id', 'contact_requests.listing_id')
                    ->whereColumn('listing_assignments.organization_id', 'contact_requests.organization_id')
                    ->whereNull('unassigned_at')
                    ->whereIn('organization_member_id', $employees->select('id'))
                    ->whereIn('listing_id', Listing::query()->select('id')));
            if ($personal) {
                $query->orWhere('recipient_user_id', $user->id);
            }
        });
    }
}

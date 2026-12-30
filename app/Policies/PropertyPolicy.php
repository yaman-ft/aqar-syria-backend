<?php

namespace App\Policies;

use App\Authorization\AccountCompatibility;
use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission as Permission;
use App\Enums\AuthorizationRole as Role;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;

class PropertyPolicy
{
    public function viewAny(User $user): Response
    {
        return $this->personalPermission($user) ? Response::allow() : Response::deny();
    }

    public function create(User $user, ?Organization $organization = null): Response
    {
        if ($organization === null) {
            return $this->viewAny($user);
        }

        $membership = $this->membership($user, $organization);

        return match (true) {
            $membership === null => Response::denyAsNotFound(),
            $this->manages($membership) => Response::allow(),
            default => Response::deny(),
        };
    }

    public function view(User $user, Property $property): Response
    {
        return $this->access($user, $property, assigned: true);
    }

    public function update(User $user, Property $property): Response
    {
        return $this->access($user, $property, assigned: true);
    }

    public function delete(User $user, Property $property): Response
    {
        return $this->access($user, $property);
    }

    public function updateAvailability(User $user, Property $property): Response
    {
        return $this->assignedMutation($user, $property, Permission::UpdateAssignedPropertyAvailability);
    }

    public function manageMedia(User $user, Property $property): Response
    {
        return $this->assignedMutation($user, $property, Permission::ManageAssignedPropertyMedia);
    }

    private function assignedMutation(User $user, Property $property, Permission $permission): Response
    {
        $access = $this->update($user, $property);
        if ($access->denied() || $property->organization_id === null) {
            return $access;
        }

        $membership = $this->membership($user, $property->organization);

        return $membership !== null && ($this->manages($membership)
            || $membership->permissions()->where('name', $permission->value)
                ->where('guard_name', Role::GUARD)->exists())
            ? Response::allow() : Response::deny();
    }

    public function assign(User $user, Property $property): Response
    {
        return $property->organization_id === null ? Response::denyAsNotFound() : $this->access($user, $property);
    }

    public function visibleProperties(User $user, ?Organization $organization): Builder
    {
        $query = Property::query();

        if ($organization === null) {
            $this->viewAny($user)->authorize();

            return $query->whereNull('organization_id')->whereNull('company_id')->where('legacy_company_unmapped', false)
                ->where(fn (Builder $owner) => $owner->where('owner_user_id', $user->id)
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('owner_user_id')->where('owner_id', $user->uuid)));
        }

        $membership = $this->membership($user, $organization);
        if ($membership === null) {
            Response::denyAsNotFound()->authorize();
        }

        $query->where('organization_id', $organization->id);

        if ($this->manages($membership)) {
            return $query;
        }

        if (! $this->updatesAssigned($membership)) {
            Response::deny()->authorize();
        }

        return $query->whereHas('assignees', fn (Builder $members) => $members->whereKey($membership->id));
    }

    private function access(User $user, Property $property, bool $assigned = false): Response
    {
        if ($property->organization_id === null) {
            $owns = $property->owner_user_id === null
                ? $property->owner_id === $user->uuid
                : (int) $property->owner_user_id === $user->id;

            if ($property->company_id !== null || $property->legacy_company_unmapped || ! $owns) {
                return Response::denyAsNotFound();
            }

            return $this->viewAny($user);
        }

        $membership = $this->membership($user, $property->organization);

        if ($membership === null) {
            return Response::denyAsNotFound();
        }

        if ($this->manages($membership)) {
            return Response::allow();
        }

        if (! $property->assignees()->whereKey($membership->id)->exists()) {
            return Response::denyAsNotFound();
        }

        return $assigned && $this->updatesAssigned($membership) ? Response::allow() : Response::deny();
    }

    private function membership(User $user, Organization $organization): ?OrganizationMember
    {
        if (! AccountCompatibility::canUseOrganization($user)
            || ! $user->isActive() || ! $user->hasVerifiedEmail() || $organization->status !== Organization::ACTIVE) {
            return null;
        }

        return $organization->memberships()->whereBelongsTo($user)
            ->where('membership_status', OrganizationMember::ACTIVE)->first();
    }

    private function personalPermission(User $user): bool
    {
        return AccountCompatibility::canCreatePersonalResources($user)
            && $user->isActive() && $user->hasVerifiedEmail()
            && RoleAuthorization::allows($user, Permission::UpdateOwnProperty, Role::PropertyOwner);
    }

    private function manages(OrganizationMember $membership): bool
    {
        return RoleAuthorization::allows($membership, Permission::ManageOrganizationProperties, Role::CompanyAdmin, Role::Developer);
    }

    private function updatesAssigned(OrganizationMember $membership): bool
    {
        return RoleAuthorization::allows($membership, Permission::UpdateAssignedProperty, Role::CompanyEmployee);
    }
}

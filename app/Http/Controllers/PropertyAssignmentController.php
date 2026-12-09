<?php

namespace App\Http\Controllers;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\OrganizationMember;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PropertyAssignmentController extends Controller
{
    public function update(Request $request, Property $property, string $membership): Response
    {
        DB::transaction(function () use ($request, $property, $membership): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            Gate::authorize('assign', $locked);
            $employee = $this->member($locked, $membership);
            abort_unless($employee->membership_status === OrganizationMember::ACTIVE
                && RoleAuthorization::allows($employee, AuthorizationPermission::UpdateAssignedProperty, AuthorizationRole::CompanyEmployee), 404);

            if (! $locked->assignees()->whereKey($employee->id)->exists()) {
                $locked->assignees()->attach($employee->id, [
                    'organization_id' => $locked->organization_id,
                    'assigned_by' => $request->user()->id,
                ]);
            }
        }, attempts: 3);

        return response()->noContent();
    }

    public function destroy(Property $property, string $membership): Response
    {
        DB::transaction(function () use ($property, $membership): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            Gate::authorize('assign', $locked);
            $locked->assignees()->detach($this->member($locked, $membership)->id);
        }, attempts: 3);

        return response()->noContent();
    }

    private function member(Property $property, string $membership): OrganizationMember
    {
        return $property->organization->memberships()->findOrFail($membership);
    }
}

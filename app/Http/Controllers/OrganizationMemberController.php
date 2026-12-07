<?php

namespace App\Http\Controllers;

use App\Actions\ManageOrganization;
use App\Http\Requests\UpdateOrganizationMemberRequest;
use App\Http\Resources\OrganizationMemberResource;
use App\Models\Organization;
use App\Models\OrganizationMember;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrganizationMemberController extends Controller
{
    public function index(Organization $organization): AnonymousResourceCollection
    {
        Gate::authorize('manageMembers', $organization);

        return OrganizationMemberResource::collection($organization->memberships()->with('user', 'roles')->orderBy('id')->paginate(25));
    }

    public function update(
        UpdateOrganizationMemberRequest $request, Organization $organization, OrganizationMember $membership, ManageOrganization $organizations,
    ): OrganizationMemberResource {
        return new OrganizationMemberResource($organizations->updateMembership(
            $request->user(), $organization, $membership, $request->validated(),
        ));
    }
}

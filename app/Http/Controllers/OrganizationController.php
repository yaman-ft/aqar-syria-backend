<?php

namespace App\Http\Controllers;

use App\Actions\ManageOrganization;
use App\Http\Requests\UpdateOrganizationRequest;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\PublicOrganizationResource;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrganizationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return PublicOrganizationResource::collection(Organization::visibleTo($request->user())->orderBy('id')->paginate(25));
    }

    public function show(Organization $organization): PublicOrganizationResource
    {
        Gate::authorize('view', $organization);

        return Gate::allows('update', $organization)
            ? new OrganizationResource($organization)
            : new PublicOrganizationResource($organization);
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization, ManageOrganization $organizations): OrganizationResource
    {
        return new OrganizationResource($organizations->updateProfile($request->user(), $organization, $request->validated()));
    }
}

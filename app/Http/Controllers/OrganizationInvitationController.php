<?php

namespace App\Http\Controllers;

use App\Actions\ManageOrganizationInvitations;
use App\Http\Requests\RespondToOrganizationInvitationRequest;
use App\Http\Requests\StoreOrganizationInvitationRequest;
use App\Http\Resources\OrganizationInvitationResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrganizationInvitationController extends Controller
{
    public function index(Organization $organization): AnonymousResourceCollection
    {
        Gate::authorize('manageMembers', $organization);

        return OrganizationInvitationResource::collection($organization->invitations()->latest('id')->paginate(25));
    }

    public function store(StoreOrganizationInvitationRequest $request, Organization $organization, ManageOrganizationInvitations $invitations): JsonResponse
    {
        [$invitation, $sent] = $invitations->invite($request->user(), $organization, $request->validated('email'));

        return (new OrganizationInvitationResource($invitation))->additional(['mail_sent' => $sent])->response()->setStatusCode(201);
    }

    public function accept(RespondToOrganizationInvitationRequest $request, ManageOrganizationInvitations $invitations): OrganizationInvitationResource
    {
        return new OrganizationInvitationResource($invitations->respond($request->user(), $request->validated('token'), true));
    }

    public function reject(RespondToOrganizationInvitationRequest $request, ManageOrganizationInvitations $invitations): OrganizationInvitationResource
    {
        return new OrganizationInvitationResource($invitations->respond($request->user(), $request->validated('token'), false));
    }
}

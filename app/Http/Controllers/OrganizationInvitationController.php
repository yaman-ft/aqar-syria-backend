<?php

namespace App\Http\Controllers;

use App\Actions\ManageOrganizationInvitations;
use App\Actions\RegisterInvitedEmployee;
use App\Http\Requests\InspectEmployeeInvitationRequest;
use App\Http\Requests\RegisterEmployeeRequest;
use App\Http\Requests\RespondToOrganizationInvitationRequest;
use App\Http\Requests\StoreOrganizationInvitationRequest;
use App\Http\Resources\OrganizationInvitationResource;
use App\Http\Resources\UserResource;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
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

    public function inspect(InspectEmployeeInvitationRequest $request): JsonResponse
    {
        $hash = hash('sha256', $request->validated('token'));
        $invitation = OrganizationInvitation::with('organization')->where('token_hash', $hash)->firstOrFail();
        abort_unless($invitation->organization->status === Organization::ACTIVE
            && $invitation->status->value === 'pending' && $invitation->delivery_confirmed_at !== null
            && $invitation->expires_at->isFuture(), 409, 'This invitation is no longer available.');

        return response()->json(['data' => [
            'email' => $invitation->email,
            'organization' => ['id' => $invitation->organization_id, 'name_ar' => $invitation->organization->name_ar, 'name_en' => $invitation->organization->name_en],
            'expires_at' => $invitation->expires_at,
            'status' => $invitation->status->value,
        ]]);
    }

    public function register(RegisterEmployeeRequest $request, RegisterInvitedEmployee $registration): JsonResponse
    {
        $user = $registration->handle($request->validated('token'), $request->validated());
        $request->session()->regenerate();
        auth('web')->login($user);
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'data' => new OrganizationInvitationResource(OrganizationInvitation::where('responded_by', $user->id)->latest('id')->firstOrFail()),
            'account' => new UserResource($user->load('roles', 'profile')),
            'message' => 'Employee account created. Verify your email to continue.',
        ], 201)->header('Cache-Control', 'private, no-store');
    }

    public function decline(InspectEmployeeInvitationRequest $request, ManageOrganizationInvitations $invitations): OrganizationInvitationResource
    {
        return new OrganizationInvitationResource($invitations->decline($request->validated('token')));
    }
}

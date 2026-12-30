<?php

namespace App\Http\Controllers;

use App\Actions\ManageOrganization;
use App\Authorization\AccountCompatibility;
use App\Enums\OrganizationStatus;
use App\Http\Requests\ReviewOrganizationApplicationRequest;
use App\Http\Requests\StoreOrganizationApplicationRequest;
use App\Http\Resources\OrganizationApplicationResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrganizationApplicationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless(AccountCompatibility::canApplyForOrganization($request->user()), 403);

        return OrganizationApplicationResource::collection(Organization::whereNotNull('application_submitted_at')
            ->whereBelongsTo($request->user(), 'creator')->latest('id')->paginate(25));
    }

    public function store(StoreOrganizationApplicationRequest $request, ManageOrganization $organizations): JsonResponse
    {
        return (new OrganizationApplicationResource($organizations->apply($request->user(), $request->validated())))
            ->response()->setStatusCode(201);
    }

    public function reviewQueue(): AnonymousResourceCollection
    {
        Gate::authorize('access-platform-admin');

        return OrganizationApplicationResource::collection(Organization::whereNotNull('application_submitted_at')
            ->where('status', OrganizationStatus::Pending->value)->orderBy('id')->paginate(25));
    }

    public function review(ReviewOrganizationApplicationRequest $request, string $application, ManageOrganization $organizations): OrganizationApplicationResource
    {
        $organization = Organization::whereNotNull('application_submitted_at')->findOrFail((int) $application);

        return new OrganizationApplicationResource($organizations->review(
            $request->user(), $organization, $request->validated('decision') === 'approve', $request->validated('reason'),
        ));
    }
}

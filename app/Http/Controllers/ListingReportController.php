<?php

namespace App\Http\Controllers;

use App\Actions\ManageListingReport;
use App\Enums\AuthorizationPermission;
use App\Http\Requests\TrustRequest;
use App\Http\Resources\ListingReportResource;
use App\Models\ListingReport;
use App\Policies\TrustPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ListingReportController
{
    public function index(TrustRequest $request)
    {
        $page = $this->scope($request)->when($request->validated('status'), fn ($query, $status) => $query->where('status', $status))->latest('id')->simplePaginate((int) $request->validated('per_page', 20),
            page: (int) $request->validated('page', 1))->withQueryString();

        return ListingReportResource::collection($page);
    }

    public function show(Request $request, int $report): ListingReportResource
    {
        return new ListingReportResource($this->scope($request)->findOrFail($report));
    }

    public function submit(TrustRequest $request, ManageListingReport $action)
    {
        return (new ListingReportResource($action->create($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function review(TrustRequest $request, int $report, ManageListingReport $action): ListingReportResource
    {
        return new ListingReportResource($action->review($request->user(), $report, $request->validated('status'), $request->validated('reason')));
    }

    private function scope(Request $request): Builder
    {
        $query = ListingReport::query();
        if ($request->routeIs('report.admin.*')) {
            abort_unless(app(TrustPolicy::class)->platform($request->user(), AuthorizationPermission::ReviewListingReports), 403);

            return $query;
        }

        return $query->where('reporter_id', $request->user()->id);
    }
}

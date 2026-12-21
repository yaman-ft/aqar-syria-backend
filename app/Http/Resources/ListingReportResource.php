<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only([
            'id', 'listing_id', 'reason', 'description', 'status', 'decision_reason', 'reviewed_at', 'created_at',
            ...($request->routeIs('report.admin.*', 'report.review') ? ['reporter_id', 'reviewer_id'] : []),
        ]);
    }
}

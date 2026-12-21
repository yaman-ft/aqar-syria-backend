<?php

namespace App\Actions;

use App\Enums\AuthorizationPermission;
use App\Models\Listing;
use App\Models\ListingReport;
use App\Models\User;
use App\Policies\TrustPolicy;
use Illuminate\Support\Facades\DB;

class ManageListingReport
{
    public const REASONS = ['fraud', 'misleading_information', 'duplicate_listing', 'inappropriate_content', 'incorrect_price', 'unavailable_property', 'other'];

    public function __construct(private LockContactListing $lock, private TrustPolicy $policy) {}

    public function create(User $actor, array $data): ListingReport
    {
        return DB::transaction(function () use ($actor, $data): ListingReport {
            $this->lock->execute((int) $data['listing_id']);
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($user->isActive() && $user->hasVerifiedEmail(), 403);
            Listing::publiclyVisible()->findOrFail($data['listing_id']);
            abort_if(ListingReport::query()->where('listing_id', $data['listing_id'])->where('reporter_id', $user->id)
                ->whereIn('status', ['open', 'under_review'])->exists(), 409);

            return ListingReport::query()->forceCreate([...$data, 'reporter_id' => $user->id, 'status' => 'open']);
        }, attempts: 3);
    }

    public function review(User $actor, int $id, string $target, string $reason): ListingReport
    {
        abort_unless($this->policy->platform($actor, AuthorizationPermission::ReviewListingReports), 403);

        return DB::transaction(function () use ($actor, $id, $target, $reason): ListingReport {
            $reviewer = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($this->policy->platform($reviewer, AuthorizationPermission::ReviewListingReports), 403);
            $report = ListingReport::query()->lockForUpdate()->findOrFail($id);
            $from = $report->status;
            abort_unless(($from === 'open' && in_array($target, ['under_review', 'resolved', 'dismissed'], true))
                || ($from === 'under_review' && in_array($target, ['resolved', 'dismissed'], true)), 409);
            $report->forceFill(['status' => $target, 'reviewer_id' => $reviewer->id, 'reviewed_at' => now(), 'decision_reason' => $reason])->save();
            TrustAudit::record($reviewer->id, 'report', $id, $from, $target);
            if ($target !== 'under_review') {
                RecordMarketplaceNotification::record('report', $id, $target);
            }

            return $report;
        }, attempts: 3);
    }
}

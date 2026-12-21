<?php

namespace App\Actions;

use App\Jobs\DeliverMarketplaceEvent;
use App\Models\Listing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class QueueMarketplaceNotifications
{
    public function reminders(): void
    {
        [$early,$late] = config('trust.reminder_hours');
        $early = max($early, $late + 1);
        $now = now('UTC');
        Listing::publiclyVisible()->where('expires_at', '<=', $now->copy()->addHours($early)->format('Y-m-d H:i:s.u'))
            ->select(['id', 'expires_at'])->chunkById(200, function ($listings) use ($now, $late): void {
                foreach ($listings as $listing) {
                    $window = $listing->expires_at->lte($now->copy()->addHours($late)) ? 'late' : 'early';
                    RecordMarketplaceNotification::record('listing_reminder', $listing->id, $window, $listing->expires_at->format('YmdHis.u'));
                }
            });
    }

    public function enqueue(): void
    {
        DB::transaction(function (): void {
            $events = DB::table('marketplace_notification_events')->whereNull('queued_at')->whereNull('processed_at')
                ->orderBy('id')->limit(200)->lockForUpdate()->get(['id']);
            foreach ($events as $event) {
                // Both tables use the default database connection, so a failed insert rolls back the claim.
                Queue::connection('marketplace')->push(new DeliverMarketplaceEvent($event->id));
                DB::table('marketplace_notification_events')->where('id', $event->id)->update(['queued_at' => now()]);
            }
        }, attempts: 3);
    }
}

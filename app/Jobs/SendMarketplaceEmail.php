<?php

namespace App\Jobs;

use App\Actions\MarketplaceNotificationRecipients;
use App\Notifications\MarketplaceUpdate;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class SendMarketplaceEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 45;

    public function __construct(public readonly int $notificationId) {}

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(MarketplaceNotificationRecipients $recipients): void
    {
        DB::transaction(function () use ($recipients): void {
            $query = DB::table('marketplace_notifications')->where('id', $this->notificationId);
            $notification = $query->lockForUpdate()->first();
            if (! $notification || $notification->emailed_at !== null) {
                return;
            }
            $event = DB::table('marketplace_notification_events')->where('id', $notification->event_id)->first();
            foreach ($recipients->resolve($event, $notification->user_id) as $user) {
                try {
                    $user->notifyNow(new MarketplaceUpdate);
                } catch (Throwable) {
                    // Provider failures can contain mail transport or recipient details.
                    throw new RuntimeException('Marketplace email delivery failed.');
                }
                $query->update(['emailed_at' => now()]);
            }
        });
    }
}

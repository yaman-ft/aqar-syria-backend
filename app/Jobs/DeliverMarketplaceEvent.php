<?php

namespace App\Jobs;

use App\Actions\MarketplaceNotificationRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class DeliverMarketplaceEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly int $eventId) {}

    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(MarketplaceNotificationRecipients $recipients): void
    {
        DB::transaction(function () use ($recipients): void {
            $event = DB::table('marketplace_notification_events')->where('id', $this->eventId)->lockForUpdate()->first();
            if (! $event || $event->processed_at !== null) {
                return;
            }
            foreach ($recipients->resolve($event) as $user) {
                $id = DB::table('marketplace_notifications')->insertGetId([
                    'user_id' => $user->id, 'event_id' => $event->id, 'created_at' => now(),
                ]);
                Queue::connection('marketplace')->push(new SendMarketplaceEmail($id));
            }
            DB::table('marketplace_notification_events')->where('id', $event->id)->update(['processed_at' => now()]);
        }, attempts: 3);
    }
}

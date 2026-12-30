<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;

class RecordMarketplaceNotification
{
    // Write in the same transaction as the business decision.
    public static function record(
        string $type,
        int $id,
        string $transition,
        ?string $cycle = null,
        ?int $recipientUserId = null,
    ): void {
        DB::table('marketplace_notification_events')->insertOrIgnore([
            'event_key' => implode(':', array_filter([$type, $id, $transition, $cycle, $recipientUserId], static fn ($value) => $value !== null)),
            'type' => $type, 'subject_id' => $id, 'recipient_user_id' => $recipientUserId,
            'transition' => $transition, 'cycle' => $cycle, 'created_at' => now(),
        ]);
    }
}

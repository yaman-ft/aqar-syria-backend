<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;

class RecordMarketplaceNotification
{
    // Write in the same transaction as the business decision.
    public static function record(string $type, int $id, string $transition, ?string $cycle = null): void
    {
        DB::table('marketplace_notification_events')->insertOrIgnore([
            'event_key' => implode(':', [$type, $id, $transition, $cycle]), 'type' => $type, 'subject_id' => $id,
            'transition' => $transition, 'cycle' => $cycle, 'created_at' => now(),
        ]);
    }
}

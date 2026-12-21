<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;

class TrustAudit
{
    public static function record(int $actor, string $subject, int $id, string $from, string $to): void
    {
        DB::table('trust_audit_entries')->insert([
            'actor_id' => $actor, 'subject_type' => $subject, 'subject_id' => $id,
            'from_status' => $from, 'to_status' => $to, 'created_at' => now(),
        ]);
    }
}

<?php

return [
    'document_kib' => max(1, min(10240, (int) env('VERIFICATION_DOCUMENT_KIB', 10240))),
    'document_count' => max(1, min(5, (int) env('VERIFICATION_DOCUMENT_COUNT', 5))),
    'reports_per_minute' => max(1, (int) env('LISTING_REPORTS_PER_MINUTE', 4)),
    'reminder_hours' => [max(2, min(359, (int) env('LISTING_EARLY_REMINDER_HOURS', 120))), max(1, min(358, (int) env('LISTING_LATE_REMINDER_HOURS', 24)))],
];

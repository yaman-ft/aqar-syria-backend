<?php

return [
    'per_minute' => (int) env('CONTACT_REQUESTS_PER_MINUTE', 3),
    'per_day' => (int) env('CONTACT_REQUESTS_PER_DAY', 15),
    'reopen_delay_seconds' => (int) env('CONTACT_REQUEST_REOPEN_DELAY_SECONDS', 0),
];

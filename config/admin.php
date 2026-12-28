<?php

return [
    'locale' => env('ADMIN_LOCALE', 'ar'),
    'require_mfa' => (bool) env('ADMIN_REQUIRE_MFA', false),
    'session' => [
        'idle_timeout_minutes' => env('ADMIN_SESSION_IDLE_TIMEOUT', 30),
        'absolute_timeout_minutes' => env('ADMIN_SESSION_ABSOLUTE_TIMEOUT', 1440),
        'warning_minutes' => env('ADMIN_SESSION_WARNING_MINUTES', 5),
    ],
];

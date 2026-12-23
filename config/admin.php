<?php

return [
    'locale' => env('ADMIN_LOCALE', 'en'),
    'require_mfa' => (bool) env('ADMIN_REQUIRE_MFA', false),
];

<?php

return [
    'locale' => env('ADMIN_LOCALE', 'ar'),
    'require_mfa' => (bool) env('ADMIN_REQUIRE_MFA', false),
];

<?php

declare(strict_types=1);

return [
    'session_name' => env('SESSION_NAME', 'clarity_session'),
    'session_lifetime' => (int) env('SESSION_LIFETIME', '7200'),
    'otp_ttl_seconds' => 600,
    'otp_max_attempts' => 5,
];

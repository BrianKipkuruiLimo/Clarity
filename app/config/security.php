<?php

declare(strict_types=1);

// Values below implement the owner-approved defaults recorded in docs/DECISIONS.md (D-034, D-035).
return [
    'session_name' => env('SESSION_NAME', 'clarity_session'),
    // Absolute session lifetime and idle timeout, in seconds.
    'session_lifetime' => (int) env('SESSION_LIFETIME', '7200'),
    'session_idle_timeout' => (int) env('SESSION_IDLE_TIMEOUT', '1800'),
    'password_min_length' => 12,

    'access_code' => [
        'length' => 6,
        // Codes are relayed by the administrator off-platform, so they live longer than an SMS-only OTP.
        'ttl_seconds' => 86400,
        'max_attempts' => 5,
        // Window after a successful code entry in which the person must set their password.
        'password_window_seconds' => 900,
    ],

    // [maximum attempts, window in seconds]
    'rate_limits' => [
        'login_per_account' => [5, 900],
        'login_per_ip' => [30, 900],
        'access_code_per_ip' => [10, 900],
        'guest_enquiry_per_ip' => [5, 3600],
    ],
];

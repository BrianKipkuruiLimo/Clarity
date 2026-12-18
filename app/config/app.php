<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'Clarity Media Place'),
    'env' => env('APP_ENV', 'production'),
    // Detailed error output is only ever shown when APP_ENV is explicitly "local".
    'debug' => env('APP_ENV', 'production') === 'local',
    'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/'),
    // Storage is always UTC (D-017); this zone is used only when showing dates to people.
    'timezone' => env('APP_TIMEZONE', 'UTC'),
    'currency' => 'KES',
    // Secret used to key HMACs (access codes). Must be at least 32 random bytes in hex.
    'key' => env('APP_KEY', ''),
    // Name of a request header set by a trusted reverse proxy that carries the real client IP,
    // for example "X-Forwarded-For". Empty means REMOTE_ADDR is used as-is.
    'client_ip_header' => env('CLIENT_IP_HEADER', ''),
];

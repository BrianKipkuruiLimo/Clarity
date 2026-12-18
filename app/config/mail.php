<?php

declare(strict_types=1);

// Outgoing email (D-037). Sent by the built-in SMTP client in app/core/Mailer.php.
return [
    'host' => (string) env('SMTP_HOST', ''),
    'port' => (int) env('SMTP_PORT', 587),
    'user' => (string) env('SMTP_USER', ''),
    'pass' => (string) env('SMTP_PASS', ''),
    'from' => (string) env('SMTP_FROM', ''),
    'from_name' => (string) env('SMTP_FROM_NAME', env('APP_NAME', 'Clarity Media Place')),
    // "tls" = STARTTLS (usually port 587), "ssl" = TLS from the start (usually 465),
    // "none" = unencrypted, accepted only for a mail relay on this machine.
    'encryption' => (string) env('SMTP_ENCRYPTION', ((int) env('SMTP_PORT', 587)) === 465 ? 'ssl' : 'tls'),
    'timeout' => 10,
    // Where "new order" alerts go. Comma-separated. Empty means every active Super Administrator.
    'studio_recipients' => (string) env('STUDIO_NOTIFY_EMAIL', ''),
];

<?php

declare(strict_types=1);

final class EmailService
{
    public static function send(string $recipient, string $subject, string $body): bool
    {
        $recipient = filter_var($recipient, FILTER_VALIDATE_EMAIL);
        if ($recipient === false) {
            return false;
        }

        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . (env('SMTP_FROM', 'noreply@localhost')),
        ];

        return mail($recipient, $subject, $body, implode("\r\n", $headers));
    }
}

<?php

declare(strict_types=1);

final class CSRF
{
    public static function token(): string
    {
        $_SESSION['_csrf'] ??= bin2hex(random_bytes(32));
        return $_SESSION['_csrf'];
    }

    public static function validate(): void
    {
        $token = is_string($_POST['_csrf'] ?? null) ? $_POST['_csrf'] : '';
        if (!hash_equals($_SESSION['_csrf'] ?? '', $token)) {
            http_response_code(403);
            exit('Invalid CSRF token');
        }
    }
}

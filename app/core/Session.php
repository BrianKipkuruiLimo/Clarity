<?php

declare(strict_types=1);

final class Session
{
    public static function start(array $config): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name($config['session_name']);
        session_set_cookie_params([
            'lifetime' => $config['session_lifetime'],
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $_SESSION['_created_at'] ??= time();
        if (time() - $_SESSION['_created_at'] > 900) {
            session_regenerate_id(true);
            $_SESSION['_created_at'] = time();
        }
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }
}

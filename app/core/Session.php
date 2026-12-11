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
        $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';

        // Render terminates TLS at its edge and forwards the original scheme in this header.
        if (getenv('RENDER') === 'true') {
            $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
            $isHttps = $isHttps || $forwardedProto === 'https';
        }

        session_set_cookie_params([
            'lifetime' => $config['session_lifetime'],
            'path' => '/',
            'secure' => $isHttps,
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

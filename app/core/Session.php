<?php

declare(strict_types=1);

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $config = Config::get('security');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) $config['session_lifetime']);
        session_name($config['session_name']);

        $isHttps = self::isHttps();

        // Lifetime 0 keeps the cookie for the browser session only; expiry is enforced below.
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        $idleExpired = isset($_SESSION['_last_activity'])
            && $now - (int) $_SESSION['_last_activity'] > (int) $config['session_idle_timeout'];
        $absoluteExpired = isset($_SESSION['_started_at'])
            && $now - (int) $_SESSION['_started_at'] > (int) $config['session_lifetime'];
        if ($idleExpired || $absoluteExpired) {
            $wasSignedIn = !empty($_SESSION['user']);
            self::reset();
            if ($wasSignedIn) {
                flash('info', 'You were signed out because your session expired. Please sign in again.');
            }
        }

        $_SESSION['_started_at'] ??= $now;
        $_SESSION['_last_activity'] = $now;
        $_SESSION['_rotated_at'] ??= $now;
        if ($now - (int) $_SESSION['_rotated_at'] > 900) {
            session_regenerate_id(true);
            $_SESSION['_rotated_at'] = $now;
        }
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['_rotated_at'] = time();
    }

    /** Discard all session data and issue a new session id. */
    public static function reset(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        $now = time();
        $_SESSION['_started_at'] = $now;
        $_SESSION['_last_activity'] = $now;
        $_SESSION['_rotated_at'] = $now;
    }

    public static function isHttps(): bool
    {
        $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        // Render terminates TLS at its edge and forwards the original scheme in this header.
        if (getenv('RENDER') === 'true') {
            $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
            $isHttps = $isHttps || $forwardedProto === 'https';
        }
        return $isHttps;
    }
}

<?php

declare(strict_types=1);

final class Auth
{
    public static function login(array $user): void
    {
        Session::regenerate();
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'company_id' => isset($user['company_id']) ? (int) $user['company_id'] : null,
            'name' => $user['name'],
            'role' => $user['role'],
        ];
    }

    public static function check(): bool
    {
        return !empty($_SESSION['user']);
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function role(): ?string
    {
        return $_SESSION['user']['role'] ?? null;
    }

    public static function requireRole(array $roles): void
    {
        if (!self::check() || !in_array(self::role(), $roles, true)) {
            http_response_code(403);
            exit('Forbidden');
        }
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}

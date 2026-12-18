<?php

declare(strict_types=1);

final class Auth
{
    public const STAFF_ROLES = ['super_admin', 'designer'];

    /** @var array<int, array<string, true>> permission cache per user id for this request */
    private static array $permissionCache = [];

    public static function login(array $user): void
    {
        Session::regenerate();
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'company_id' => isset($user['company_id']) ? (int) $user['company_id'] : null,
            'name' => $user['name'],
            'role' => $user['role'],
            'session_version' => (int) ($user['session_version'] ?? 1),
        ];
    }

    /**
     * Re-check the signed-in account against the database on every request, so disabling an
     * account, resetting its password or changing its role takes effect immediately rather than
     * when the session expires. Called from public/index.php.
     */
    public static function refresh(): void
    {
        $sessionUser = self::user();
        if ($sessionUser === null) {
            return;
        }
        $current = Database::fetchOne(
            'SELECT id, company_id, name, role, status, session_version FROM users WHERE id = :id',
            ['id' => $sessionUser['id']]
        );
        $stillValid = $current !== null
            && $current['status'] === 'active'
            && $current['role'] === $sessionUser['role']
            && (int) $current['session_version'] === (int) ($sessionUser['session_version'] ?? 0);

        if (!$stillValid) {
            Session::reset();
            flash('info', 'You have been signed out. Please sign in again.');
            return;
        }
        $_SESSION['user']['name'] = $current['name'];
        $_SESSION['user']['company_id'] = (int) $current['company_id'];
    }

    public static function check(): bool
    {
        return !empty($_SESSION['user']);
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function id(): ?int
    {
        return isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
    }

    public static function companyId(): ?int
    {
        return isset($_SESSION['user']['company_id']) ? (int) $_SESSION['user']['company_id'] : null;
    }

    public static function role(): ?string
    {
        return $_SESSION['user']['role'] ?? null;
    }

    public static function isStaff(): bool
    {
        return in_array(self::role(), self::STAFF_ROLES, true);
    }

    public static function isSuperAdmin(): bool
    {
        return self::role() === 'super_admin';
    }

    public static function isClient(): bool
    {
        return self::role() === 'client';
    }

    /** Super Administrators can do everything; designers only what they were granted; clients nothing here. */
    public static function can(string $permission): bool
    {
        $userId = self::id();
        if ($userId === null || !Permissions::isValid($permission)) {
            return false;
        }
        if (self::isSuperAdmin()) {
            return true;
        }
        if (self::role() !== 'designer') {
            return false;
        }
        if (!isset(self::$permissionCache[$userId])) {
            $rows = Database::fetchAll('SELECT permission FROM user_permissions WHERE user_id = :user_id', ['user_id' => $userId]);
            self::$permissionCache[$userId] = array_fill_keys(array_column($rows, 'permission'), true);
        }
        return isset(self::$permissionCache[$userId][$permission]);
    }

    /** Send signed-out visitors to the login page, returning them here afterwards. */
    public static function requireLogin(): void
    {
        if (!self::check()) {
            if (!is_post()) {
                $_SESSION['_intended'] = safe_local_path((string) ($_SERVER['REQUEST_URI'] ?? '/'));
            }
            flash('info', 'Please sign in to continue.');
            redirect('/account/login');
        }
    }

    /** The page saved by requireLogin(), if it suits this role; otherwise the role's home page. */
    public static function takeIntendedPath(string $role): string
    {
        $intended = safe_local_path((string) ($_SESSION['_intended'] ?? ''), '');
        unset($_SESSION['_intended']);
        $isAdminPath = str_starts_with($intended, '/admin');
        $isAccountPath = str_starts_with($intended, '/account');
        if ($intended === '' || ($isAdminPath && $role === 'client') || ($isAccountPath && $role !== 'client')) {
            return User::homeFor($role);
        }
        return $intended;
    }

    public static function requireRole(array $roles): void
    {
        self::requireLogin();
        if (!in_array(self::role(), $roles, true)) {
            abort(403, 'Your account does not have access to this page.');
        }
    }

    public static function requireStaff(): void
    {
        self::requireRole(self::STAFF_ROLES);
    }

    public static function requireSuperAdmin(): void
    {
        self::requireRole(['super_admin']);
    }

    public static function requireClient(): void
    {
        self::requireRole(['client']);
    }

    /** Staff only, and designers must hold $permission. */
    public static function requirePermission(string $permission): void
    {
        self::requireStaff();
        if (!self::can($permission)) {
            abort(403, 'Your designer account has not been given permission to do this. Ask the Super Administrator.');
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

<?php

declare(strict_types=1);

final class User
{
    private const COLUMNS = 'id, company_id, name, email, phone, password_hash, role, status, session_version,
                             password_changed_at, last_login_at, created_at';

    public static function find(int $id): ?array
    {
        return Database::fetchOne('SELECT ' . self::COLUMNS . ' FROM users WHERE id = :id', ['id' => $id]);
    }

    /** Find by email (anything containing "@") or phone number in any accepted format. */
    public static function findByLogin(string $identifier): ?array
    {
        $identifier = trim($identifier);
        if (str_contains($identifier, '@')) {
            $email = Validators::email($identifier);
            return $email === null ? null
                : Database::fetchOne('SELECT ' . self::COLUMNS . ' FROM users WHERE email = :email', ['email' => $email]);
        }
        $phone = Validators::phone($identifier);
        return $phone === null ? null
            : Database::fetchOne('SELECT ' . self::COLUMNS . ' FROM users WHERE phone = :phone', ['phone' => $phone]);
    }

    /** Normalised form of a login identifier, used as the per-account rate-limit key. */
    public static function normaliseLogin(string $identifier): string
    {
        $identifier = trim($identifier);
        if (str_contains($identifier, '@')) {
            return Validators::email($identifier) ?? strtolower($identifier);
        }
        return Validators::phone($identifier) ?? $identifier;
    }

    public static function emailTaken(string $email, ?int $exceptId = null): bool
    {
        return (bool) Database::fetchValue(
            'SELECT 1 FROM users WHERE email = :email AND id <> :except_id',
            ['email' => $email, 'except_id' => $exceptId ?? 0]
        );
    }

    public static function phoneTaken(string $phone, ?int $exceptId = null): bool
    {
        return (bool) Database::fetchValue(
            'SELECT 1 FROM users WHERE phone = :phone AND id <> :except_id',
            ['phone' => $phone, 'except_id' => $exceptId ?? 0]
        );
    }

    /** Accounts of one role with their company name, for admin lists. */
    public static function listByRole(string $role): array
    {
        return Database::fetchAll(
            'SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.last_login_at, u.created_at,
                    c.id AS company_id, c.name AS company_name, c.status AS company_status
             FROM users u
             JOIN companies c ON c.id = u.company_id
             WHERE u.role = :role
             ORDER BY u.status = \'disabled\', c.name, u.name',
            ['role' => $role]
        );
    }

    /** Where to send someone after they sign in. */
    public static function homeFor(string $role): string
    {
        return $role === 'client' ? '/account/dashboard' : '/admin/dashboard';
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'super_admin' => 'Super Administrator',
            'designer' => 'Designer',
            default => 'Client',
        };
    }

    /** Bootstrap badge colour for an account status. */
    public static function statusBadge(string $status): string
    {
        return match ($status) {
            'active' => 'success',
            'pending' => 'warning',
            default => 'secondary',
        };
    }
}

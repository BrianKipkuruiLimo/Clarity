<?php

declare(strict_types=1);

final class Company
{
    public static function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT id, name, is_studio, contact_name, email, phone, address, status, verified_at, created_at
             FROM companies WHERE id = :id',
            ['id' => $id]
        );
    }

    public static function studio(): ?array
    {
        return Database::fetchOne('SELECT id, name, email, phone FROM companies WHERE is_studio = TRUE');
    }

    public static function studioId(): int
    {
        $studio = self::studio();
        if ($studio === null) {
            throw new RuntimeException('No studio company exists. Run php bin/create-super-admin.php first.');
        }
        return (int) $studio['id'];
    }

    /** Client companies (not the studio) for pick lists, active ones first. */
    public static function clients(): array
    {
        return Database::fetchAll(
            "SELECT id, name, status FROM companies WHERE is_studio = FALSE AND status <> 'archived'
             ORDER BY status = 'active' DESC, name"
        );
    }
}

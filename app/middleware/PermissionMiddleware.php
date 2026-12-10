<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Database.php';
require_once dirname(__DIR__) . '/core/Auth.php';

final class PermissionMiddleware
{
    public static function handle(string $permission): void
    {
        $user = Auth::user();
        if (!$user) {
            http_response_code(403);
            exit('Forbidden');
        }
        if (($user['role'] ?? '') === 'super_admin') {
            return;
        }

        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM user_permissions WHERE user_id = :user_id AND permission = :permission LIMIT 1'
        );
        $stmt->execute(['user_id' => $user['id'], 'permission' => $permission]);
        if (!$stmt->fetchColumn()) {
            http_response_code(403);
            exit('Forbidden');
        }
    }
}

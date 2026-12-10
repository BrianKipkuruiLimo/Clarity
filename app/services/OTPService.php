<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Database.php';

final class OTPService
{
    public static function issue(int $userId, string $phone): string
    {
        $code = (string) random_int(100000, 999999);
        $hash = hash('sha256', $code);
        $pdo = Database::connection();

        $invalidate = $pdo->prepare('UPDATE otp_codes SET consumed_at = UTC_TIMESTAMP() WHERE user_id = :user_id AND consumed_at IS NULL');
        $invalidate->execute(['user_id' => $userId]);

        $insert = $pdo->prepare(
            'INSERT INTO otp_codes (user_id, code_hash, expires_at) VALUES (:user_id, :code_hash, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE))'
        );
        $insert->execute(['user_id' => $userId, 'code_hash' => $hash]);

        return $code;
    }

    public static function verify(int $userId, string $code): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id, code_hash, attempt_count FROM otp_codes
             WHERE user_id = :user_id AND consumed_at IS NULL AND expires_at >= UTC_TIMESTAMP()
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);
        $otp = $stmt->fetch();

        if (!$otp) {
            return false;
        }

        if ((int) $otp['attempt_count'] >= 5) {
            return false;
        }

        if (!hash_equals((string) $otp['code_hash'], hash('sha256', $code))) {
            $increment = $pdo->prepare('UPDATE otp_codes SET attempt_count = attempt_count + 1 WHERE id = :id');
            $increment->execute(['id' => $otp['id']]);
            return false;
        }

        $consume = $pdo->prepare('UPDATE otp_codes SET consumed_at = UTC_TIMESTAMP() WHERE id = :id');
        $consume->execute(['id' => $otp['id']]);
        return true;
    }
}

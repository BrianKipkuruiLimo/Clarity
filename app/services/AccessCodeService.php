<?php

declare(strict_types=1);

/**
 * Administrator-issued access codes for first sign-in and account recovery (D-034, D-035).
 *
 * The plain code exists only in the issuing request and the administrator's one-time display.
 * The database keeps an HMAC bound to the user id, so a database leak does not reveal codes and
 * a hash cannot be replayed against another account.
 */
final class AccessCodeService
{
    /**
     * Issue a new code, revoking any open one. Purpose follows the account: pending accounts are
     * onboarding, active accounts are recovery.
     *
     * @return array{code: string, purpose: string, expires_at: string, sms_status: string}
     */
    public static function issue(int $userId, ?string $reason, bool $sendSms, int $issuedBy): array
    {
        $user = User::find($userId);
        if ($user === null || $user['role'] === 'super_admin') {
            throw ValidationException::single('', 'Access codes can be issued to client and designer accounts only.');
        }
        if (!in_array($user['status'], ['pending', 'active'], true)) {
            throw ValidationException::single('', 'This account is disabled. Enable it before issuing a code.');
        }

        $length = (int) Config::get('security.access_code.length', 6);
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
        $purpose = $user['status'] === 'pending' ? 'onboarding' : 'recovery';
        $ttl = (int) Config::get('security.access_code.ttl_seconds', 86400);
        $wantsSms = $sendSms && $user['phone'] !== null && SmsService::isConfigured();

        $codeId = Database::transaction(static function () use ($userId, $code, $purpose, $reason, $issuedBy, $ttl, $wantsSms): int {
            self::revokeOpenCodes($userId);
            $codeId = Database::insert(
                'INSERT INTO otp_codes (user_id, purpose, code_hash, issued_by, issue_reason, expires_at)
                 VALUES (:user_id, :purpose, :code_hash, :issued_by, :issue_reason, UTC_TIMESTAMP() + INTERVAL :ttl SECOND)',
                [
                    'user_id' => $userId,
                    'purpose' => $purpose,
                    'code_hash' => self::hash($userId, $code),
                    'issued_by' => $issuedBy,
                    'issue_reason' => $reason,
                    'ttl' => $ttl,
                ]
            );
            AuditLog::record('access_code.issued', 'user', $userId, ['purpose' => $purpose, 'code_id' => $codeId, 'sms' => $wantsSms]);
            return $codeId;
        });

        // Sent after commit so a slow SMS provider never holds a database transaction open.
        $smsStatus = 'not_sent';
        if ($wantsSms) {
            $minutes = intdiv($ttl, 3600) >= 1 ? intdiv($ttl, 3600) . ' hours' : intdiv($ttl, 60) . ' minutes';
            $message = sprintf(
                'Your %s access code is %s. It expires in %s. Enter it at %s/account/access-code',
                Config::get('app.name'),
                $code,
                $minutes,
                Config::get('app.url')
            );
            $smsStatus = SmsService::send((string) $user['phone'], $message) ? 'sent' : 'failed';
            Database::execute('UPDATE otp_codes SET sms_status = :status WHERE id = :id', ['status' => $smsStatus, 'id' => $codeId]);
        }

        return [
            'code' => $code,
            'purpose' => $purpose,
            'expires_at' => (string) Database::fetchValue('SELECT expires_at FROM otp_codes WHERE id = :id', ['id' => $codeId]),
            'sms_status' => $smsStatus,
        ];
    }

    /**
     * Check a code. On success the code is consumed and its purpose returned; otherwise null.
     * Every failure looks the same to the caller so the response does not reveal why.
     */
    public static function verify(int $userId, string $code): ?string
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if ($code === '') {
            return null;
        }
        $maxAttempts = (int) Config::get('security.access_code.max_attempts', 5);

        return Database::transaction(static function (PDO $pdo) use ($userId, $code, $maxAttempts): ?string {
            // Row lock: two simultaneous guesses cannot both be counted as the fifth attempt.
            $statement = $pdo->prepare(
                "SELECT o.id, o.purpose, o.code_hash, o.attempt_count
                 FROM otp_codes o
                 JOIN users u ON u.id = o.user_id
                 WHERE o.user_id = :user_id AND o.consumed_at IS NULL AND o.revoked_at IS NULL
                   AND o.expires_at > UTC_TIMESTAMP() AND u.status IN ('pending', 'active')
                 ORDER BY o.id DESC LIMIT 1
                 FOR UPDATE"
            );
            $statement->execute(['user_id' => $userId]);
            $row = $statement->fetch();
            if ($row === false || (int) $row['attempt_count'] >= $maxAttempts) {
                return null;
            }

            if (!hash_equals((string) $row['code_hash'], self::hash($userId, $code))) {
                $pdo->prepare('UPDATE otp_codes SET attempt_count = attempt_count + 1 WHERE id = :id')->execute(['id' => $row['id']]);
                if ((int) $row['attempt_count'] + 1 >= $maxAttempts) {
                    AuditLog::record('access_code.burned', 'user', $userId, ['code_id' => (int) $row['id']], $userId);
                }
                return null;
            }

            $pdo->prepare('UPDATE otp_codes SET consumed_at = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => $row['id']]);
            AuditLog::record('access_code.used', 'user', $userId, ['code_id' => (int) $row['id'], 'purpose' => $row['purpose']], $userId);
            return (string) $row['purpose'];
        });
    }

    public static function revokeOpenCodes(int $userId): int
    {
        return Database::execute(
            'UPDATE otp_codes SET revoked_at = UTC_TIMESTAMP() WHERE user_id = :user_id AND consumed_at IS NULL AND revoked_at IS NULL',
            ['user_id' => $userId]
        );
    }

    /** Codes issued to one user, newest first, with a computed state. */
    public static function history(?int $userId, int $limit = 50): array
    {
        $where = $userId === null ? '' : 'WHERE o.user_id = :user_id';
        $parameters = $userId === null ? [] : ['user_id' => $userId];
        return Database::fetchAll(
            "SELECT o.id, o.user_id, o.purpose, o.issue_reason, o.sms_status, o.expires_at, o.attempt_count,
                    o.consumed_at, o.revoked_at, o.created_at, u.name AS user_name, i.name AS issued_by_name,
                    CASE
                        WHEN o.consumed_at IS NOT NULL THEN 'used'
                        WHEN o.revoked_at IS NOT NULL THEN 'revoked'
                        WHEN o.attempt_count >= " . (int) Config::get('security.access_code.max_attempts', 5) . " THEN 'too_many_attempts'
                        WHEN o.expires_at <= UTC_TIMESTAMP() THEN 'expired'
                        ELSE 'open'
                    END AS state
             FROM otp_codes o
             JOIN users u ON u.id = o.user_id
             LEFT JOIN users i ON i.id = o.issued_by
             {$where}
             ORDER BY o.id DESC
             LIMIT " . max(1, $limit),
            $parameters
        );
    }

    private static function hash(int $userId, string $code): string
    {
        return hash_hmac('sha256', $userId . ':' . $code, app_key());
    }
}

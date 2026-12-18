<?php

declare(strict_types=1);

/**
 * Fixed-window attempt counter stored in MySQL, so limits hold across PHP processes.
 * Identifiers (emails, IPs) are hashed before storage.
 */
final class RateLimiter
{
    /** True when $identifier has used up its attempts for $action. Does not count an attempt. */
    public static function tooMany(string $action, string $identifier, int $maxAttempts, int $windowSeconds): bool
    {
        $hits = Database::fetchValue(
            'SELECT hits FROM rate_limits
             WHERE bucket_key = :bucket_key AND window_started_at > UTC_TIMESTAMP() - INTERVAL :window SECOND',
            ['bucket_key' => self::key($action, $identifier), 'window' => $windowSeconds]
        );
        return $hits !== false && (int) $hits >= $maxAttempts;
    }

    /** Count one attempt. */
    public static function hit(string $action, string $identifier, int $windowSeconds): void
    {
        // The hits assignment runs first and still sees the old window_started_at.
        Database::execute(
            'INSERT INTO rate_limits (bucket_key, hits, window_started_at)
             VALUES (:bucket_key, 1, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
                 hits = IF(window_started_at <= UTC_TIMESTAMP() - INTERVAL :window_a SECOND, 1, hits + 1),
                 window_started_at = IF(window_started_at <= UTC_TIMESTAMP() - INTERVAL :window_b SECOND, UTC_TIMESTAMP(), window_started_at)',
            ['bucket_key' => self::key($action, $identifier), 'window_a' => $windowSeconds, 'window_b' => $windowSeconds]
        );

        if (random_int(1, 100) === 1) {
            Database::execute('DELETE FROM rate_limits WHERE window_started_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
        }
    }

    /** Forget attempts, e.g. after a successful login. */
    public static function clear(string $action, string $identifier): void
    {
        Database::execute('DELETE FROM rate_limits WHERE bucket_key = :bucket_key', ['bucket_key' => self::key($action, $identifier)]);
    }

    /** Check a configured limit from security.rate_limits and count the attempt. Returns false when blocked. */
    public static function attempt(string $limitName, string $identifier): bool
    {
        [$max, $window] = Config::get('security.rate_limits.' . $limitName);
        if (self::tooMany($limitName, $identifier, $max, $window)) {
            return false;
        }
        self::hit($limitName, $identifier, $window);
        return true;
    }

    private static function key(string $action, string $identifier): string
    {
        return hash('sha256', $action . '|' . strtolower($identifier));
    }
}

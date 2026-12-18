<?php

declare(strict_types=1);

final class ErrorHandler
{
    public static function register(): void
    {
        // Warnings and notices usually mean a real bug (undefined key, failed file call), so they
        // stop the request instead of producing half-correct output. Deprecations are only logged.
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
                error_log(sprintf('Deprecated: %s in %s:%d', $message, $file, $line));
                return true;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
        set_exception_handler([self::class, 'handle']);
    }

    public static function handle(Throwable $exception): void
    {
        // Logs go to the PHP error log only; messages here must never contain passwords or codes.
        error_log(sprintf(
            '%s: %s in %s:%d',
            $exception::class,
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine()
        ));

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $exception->getMessage() . PHP_EOL);
            exit(1);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
        }
        $detail = Config::get('app.debug', false) ? (string) $exception : null;
        require APP_ROOT . '/app/views/errors/500.php';
    }
}

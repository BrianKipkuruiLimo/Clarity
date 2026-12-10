<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Auth.php';

final class AdminMiddleware
{
    public static function handle(): void
    {
        Auth::requireRole(['super_admin', 'designer']);
    }
}

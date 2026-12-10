<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Auth.php';

final class AuthMiddleware
{
    public static function handle(): void
    {
        if (!Auth::check()) {
            redirect('/account/login');
        }
    }
}

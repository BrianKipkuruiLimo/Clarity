<?php

declare(strict_types=1);

final class Router
{
    /** @param array<string, string> $routes */
    public static function dispatch(array $routes): void
    {
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
        $path = '/' . trim($path, '/');
        $view = $routes[$path] ?? null;

        if ($view === null) {
            http_response_code(404);
            require dirname(__DIR__, 2) . '/public/404.php';
            return;
        }

        require dirname(__DIR__, 2) . '/public/' . $view;
    }
}

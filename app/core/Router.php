<?php

declare(strict_types=1);

final class Router
{
    /**
     * Map the request path to a page script under app/pages/.
     * Page scripts live outside public/ so they can never be requested directly.
     *
     * @param array<string, string> $routes
     */
    public static function dispatch(array $routes): void
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = '/' . trim(is_string($path) ? $path : '/', '/');
        $page = $routes[$path] ?? null;

        if ($page === null) {
            abort(404, 'The page you asked for does not exist or has moved.');
        }

        require APP_ROOT . '/app/pages/' . $page;
    }
}

<?php

declare(strict_types=1);

/** Shared page layout: call View::start() before a page's HTML and View::end() after it. */
final class View
{
    /**
     * @param array{area?: string, narrow?: bool} $options area is public, account or admin
     */
    public static function start(string $title, array $options = []): void
    {
        $area = $options['area'] ?? 'public';
        $narrow = $options['narrow'] ?? false;
        require APP_ROOT . '/app/views/layouts/header.php';
    }

    public static function end(): void
    {
        require APP_ROOT . '/app/views/layouts/footer.php';
    }

    /** Render a partial from app/views/partials with its own variables. */
    public static function partial(string $name, array $data = []): void
    {
        if (preg_match('/^[a-z0-9\-\/]+$/', $name) !== 1) {
            throw new InvalidArgumentException('Invalid partial name.');
        }
        extract($data, EXTR_SKIP);
        require APP_ROOT . '/app/views/partials/' . $name . '.php';
    }
}

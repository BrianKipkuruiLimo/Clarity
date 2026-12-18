<?php

declare(strict_types=1);

// Shared start-up for web requests (public/index.php) and command-line scripts (bin/).

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/app/helpers/functions.php';
require APP_ROOT . '/app/helpers/validators.php';

spl_autoload_register(static function (string $class): void {
    if (preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $class) !== 1) {
        return;
    }
    foreach (['core', 'models', 'services'] as $directory) {
        $file = APP_ROOT . '/app/' . $directory . '/' . $class . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

date_default_timezone_set('UTC');
ErrorHandler::register();

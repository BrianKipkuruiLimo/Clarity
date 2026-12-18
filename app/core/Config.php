<?php

declare(strict_types=1);

/** Reads app/config/<file>.php arrays with dot notation: Config::get('security.access_code.ttl_seconds'). */
final class Config
{
    /** @var array<string, array<string, mixed>> */
    private static array $loaded = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        $parts = explode('.', $key);
        $file = array_shift($parts);
        if (preg_match('/^[a-z_]+$/', $file) !== 1) {
            return $default;
        }
        if (!array_key_exists($file, self::$loaded)) {
            $path = APP_ROOT . '/app/config/' . $file . '.php';
            self::$loaded[$file] = is_file($path) ? (array) require $path : [];
        }

        $value = self::$loaded[$file];
        foreach ($parts as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }
}

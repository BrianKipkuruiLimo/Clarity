<?php

declare(strict_types=1);

final class Validators
{
    public static function text(string $value, int $maxLength): ?string
    {
        $value = trim($value);
        return $value !== '' && mb_strlen($value) <= $maxLength ? $value : null;
    }

    public static function integer(mixed $value): ?int
    {
        $filtered = filter_var($value, FILTER_VALIDATE_INT);
        return $filtered === false ? null : (int) $filtered;
    }

    public static function decimal(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        $number = (float) $value;
        return is_finite($number) && $number >= 0 ? number_format($number, 2, '.', '') : null;
    }
}

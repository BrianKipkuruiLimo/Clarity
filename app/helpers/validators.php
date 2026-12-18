<?php

declare(strict_types=1);

final class Validators
{
    /** Trimmed text of 1..$maxLength characters, or null. */
    public static function text(mixed $value, int $maxLength): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        return $value !== '' && text_length($value) <= $maxLength ? $value : null;
    }

    /** Trimmed text of at most $maxLength characters; '' becomes null. Returns false when invalid. */
    public static function optionalText(mixed $value, int $maxLength): string|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            return false;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        return text_length($value) <= $maxLength ? $value : false;
    }

    public static function integer(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $filtered = filter_var($value, FILTER_VALIDATE_INT);
        return $filtered === false ? null : (int) $filtered;
    }

    public static function positiveInt(mixed $value): ?int
    {
        $number = self::integer($value);
        return $number !== null && $number > 0 ? $number : null;
    }

    /**
     * Money amount as a normalised "1234.50" string, or null.
     * Accepts digits with an optional "." and up to two decimals, and ignores thousands commas.
     * Exponents, signs and other formats are rejected.
     */
    public static function amount(mixed $value, bool $allowZero = false): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = str_replace([',', ' '], '', trim((string) $value));
        if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value) !== 1) {
            return null;
        }
        $normalised = number_format((float) $value, 2, '.', '');
        if (!$allowZero && (float) $normalised <= 0) {
            return null;
        }
        return $normalised;
    }

    public static function email(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));
        return strlen($value) <= 255 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : null;
    }

    /**
     * Normalise a phone number to E.164. Local Kenyan formats (07…, 01…, 7…) are converted to +254;
     * other countries must be entered with a leading "+".
     */
    public static function phone(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $digits = preg_replace('/[\s\-().]/', '', trim($value)) ?? '';
        if (preg_match('/^0([17]\d{8})$/', $digits, $match) === 1) {
            $digits = '+254' . $match[1];
        } elseif (preg_match('/^([17]\d{8})$/', $digits, $match) === 1) {
            $digits = '+254' . $match[1];
        } elseif (preg_match('/^254(\d{9})$/', $digits, $match) === 1) {
            $digits = '+254' . $match[1];
        }
        return preg_match('/^\+[1-9]\d{7,14}$/', $digits) === 1 ? $digits : null;
    }

    /** Y-m-d date string, or null. */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        return $date !== false && $date->format('Y-m-d') === trim($value) ? $date->format('Y-m-d') : null;
    }

    /** One of the allowed values, or null. */
    public static function oneOf(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    public static function slug(string $value, int $maxLength = 180): string
    {
        $slug = strtolower(trim($value));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');
        return substr($slug !== '' ? $slug : 'item', 0, $maxLength);
    }
}

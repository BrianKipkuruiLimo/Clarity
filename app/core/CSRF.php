<?php

declare(strict_types=1);

final class CSRF
{
    public static function token(): string
    {
        $_SESSION['_csrf'] ??= bin2hex(random_bytes(32));
        return $_SESSION['_csrf'];
    }

    /** Hidden input to place inside every POST form. */
    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . esc(self::token()) . '">';
    }

    /** public/index.php calls this for every POST, so individual pages cannot forget it. */
    public static function validate(): void
    {
        $expected = is_string($_SESSION['_csrf'] ?? null) ? $_SESSION['_csrf'] : '';
        $token = is_string($_POST['_csrf'] ?? null) ? $_POST['_csrf'] : '';
        // An empty expected token must fail too: hash_equals('', '') is true, which would let any
        // token-less POST through on a fresh session.
        if ($expected === '' || !hash_equals($expected, $token)) {
            abort(403, 'This form has expired, often because the page was open for a long time. Go back, reload the page and try again.');
        }
    }
}

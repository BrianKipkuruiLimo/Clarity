<?php

declare(strict_types=1);

function env(string $key, mixed $default = null): mixed
{
    $value = getenv($key);
    return $value !== false && $value !== '' ? $value : $default;
}

function config(string $key, mixed $default = null): mixed
{
    return Config::get($key, $default);
}

/** Escape for HTML text and double-quoted attribute contexts. */
function esc(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Redirect to a path on this site. Never pass an absolute URL taken from user input. */
function redirect(string $path): never
{
    header('Location: ' . safe_local_path($path));
    exit;
}

/**
 * Return $path only if it is a local absolute path ("/account/dashboard?x=1"); otherwise "/".
 * Rejects "//evil.example" and "/\evil.example", which browsers treat as other hosts.
 */
function safe_local_path(string $path, string $fallback = '/'): string
{
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_starts_with($path, '/\\')) {
        return $fallback;
    }
    return preg_match('/[\x00-\x1F\x7F]/', $path) === 1 ? $fallback : $path;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

/** Stop the request with an error page. */
function abort(int $status, string $message = ''): never
{
    $titles = [
        400 => 'Bad request',
        403 => 'Access denied',
        404 => 'Page not found',
        405 => 'Method not allowed',
        413 => 'Upload too large',
        429 => 'Too many attempts',
    ];
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, ($titles[$status] ?? 'Error') . ($message !== '' ? ': ' . $message : '') . PHP_EOL);
        exit(1);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    $title = $titles[$status] ?? 'Something went wrong';
    require APP_ROOT . '/app/views/errors/error.php';
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function require_post(): void
{
    if (!is_post()) {
        header('Allow: POST');
        abort(405);
    }
}

/** Trimmed string from $_POST; arrays and missing keys become ''. */
function post_string(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
}

/** Trimmed string from $_GET; arrays and missing keys become ''. */
function query_string(string $key): string
{
    return isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
}

/** Positive integer from $_POST, or null. */
function post_id(string $key): ?int
{
    return Validators::positiveInt($_POST[$key] ?? null);
}

/** Positive integer from $_GET, or null. */
function query_id(string $key): ?int
{
    return Validators::positiveInt($_GET[$key] ?? null);
}

/** Queue a one-time message for the next page the user sees. $type is a Bootstrap alert colour. */
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** @return list<array{type: string, message: string}> */
function take_flashes(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($messages) ? $messages : [];
}

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $header = (string) Config::get('app.client_ip_header', '');
    if ($header !== '') {
        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $header));
        $values = array_map('trim', explode(',', (string) ($_SERVER[$serverKey] ?? '')));
        // The proxy appends the address it saw, so the last entry is the one it vouches for.
        $candidate = end($values);
        if (is_string($candidate) && filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
            $ip = $candidate;
        }
    }
    return $ip;
}

function user_agent(): string
{
    return text_truncate((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 255);
}

// UTF-8 helpers built on PCRE so the application does not require the mbstring extension.

function is_valid_utf8(string $value): bool
{
    return preg_match('//u', $value) === 1;
}

/** Number of characters (not bytes); invalid UTF-8 counts as too long. */
function text_length(string $value): int
{
    if (!is_valid_utf8($value)) {
        return PHP_INT_MAX;
    }
    return (int) preg_match_all('/./us', $value);
}

/** First $maxCharacters characters of a UTF-8 string; invalid UTF-8 becomes ''. */
function text_truncate(string $value, int $maxCharacters): string
{
    if (!is_valid_utf8($value)) {
        return '';
    }
    return preg_match('/^.{0,' . $maxCharacters . '}/us', $value, $match) === 1 ? $match[0] : '';
}

function money(string|int|float|null $amount, ?string $currency = null): string
{
    if ($amount === null || $amount === '') {
        return '—';
    }
    return ($currency ?? (string) Config::get('app.currency', 'KES')) . ' ' . number_format((float) $amount, 2);
}

/**
 * Money arithmetic in whole cents, so totals never pick up floating-point error and no
 * extension (bcmath) is needed. Amounts are DECIMAL(12,2) strings such as "2500.00".
 */
function amount_to_cents(string $amount): int
{
    if (preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', trim($amount), $parts) !== 1) {
        throw new InvalidArgumentException('Not a money amount: ' . $amount);
    }
    $cents = (int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '0', 2, '0');
    return $parts[1] === '-' ? -$cents : $cents;
}

function cents_to_amount(int $cents): string
{
    return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
}

/** Show a UTC DATETIME/DATE string in the configured display time zone. */
function format_datetime(?string $utc, string $format = 'j M Y, H:i'): string
{
    if ($utc === null || $utc === '') {
        return '—';
    }
    $date = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $date->setTimezone(new DateTimeZone((string) Config::get('app.timezone', 'UTC')))->format($format);
}

function format_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    return (new DateTimeImmutable($date))->format('j M Y');
}

/** Human-readable label for snake_case enum values ("design_in_progress" → "Design in progress"). */
function label(string $value): string
{
    return ucfirst(str_replace('_', ' ', $value));
}

function format_bytes(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $size = (float) $bytes;
    $unit = 0;
    while ($size >= 1024 && $unit < count($units) - 1) {
        $size /= 1024;
        $unit++;
    }
    return ($unit === 0 ? (string) $bytes : number_format($size, 1)) . ' ' . $units[$unit];
}

/** " is-invalid" when $field has an error, for Bootstrap form controls. */
function invalid_class(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' is-invalid' : '';
}

/** Bootstrap feedback element for a field error, or ''. Place it right after the control. */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="invalid-feedback">' . esc($errors[$field]) . '</div>' : '';
}

/** Escaped value for refilling a form field from $values. */
function old(array $values, string $field): string
{
    $value = $values[$field] ?? '';
    return esc(is_scalar($value) ? (string) $value : '');
}

/** The configured application secret, as raw bytes. */
function app_key(): string
{
    $hex = (string) Config::get('app.key', '');
    if (strlen($hex) < 64 || !ctype_xdigit($hex)) {
        throw new RuntimeException('APP_KEY must be set to at least 64 hexadecimal characters (32 random bytes).');
    }
    return (string) hex2bin($hex);
}

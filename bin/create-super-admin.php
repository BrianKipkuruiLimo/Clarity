<?php

declare(strict_types=1);

/*
 * Create the studio's Super Administrator, or reset their password.
 *
 *   php bin/create-super-admin.php            create the studio company (if missing) and the Super Administrator
 *   php bin/create-super-admin.php --reset    set a new password for the existing Super Administrator
 *
 * This is the Super Administrator's account recovery route (D-035): it needs shell access to the
 * server, which is the trust boundary for the most privileged account. Requires the same DB_* and
 * APP_* environment variables as the website.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$reset = in_array('--reset', $argv, true);

function ask(string $question, bool $required = true): string
{
    while (true) {
        echo $question . ': ';
        $line = fgets(STDIN);
        $answer = trim($line === false ? '' : $line);
        if ($answer !== '' || !$required) {
            return $answer;
        }
        fwrite(STDERR, "  A value is required.\n");
    }
}

function askPassword(): string
{
    $minimum = (int) Config::get('security.password_min_length', 12);
    $canHide = DIRECTORY_SEPARATOR === '/' && function_exists('posix_isatty') && posix_isatty(STDIN);
    while (true) {
        if ($canHide) {
            shell_exec('stty -echo');
        }
        echo 'New password (at least ' . $minimum . ' characters): ';
        $first = trim((string) fgets(STDIN));
        echo "\nRepeat password: ";
        $second = trim((string) fgets(STDIN));
        echo "\n";
        if ($canHide) {
            shell_exec('stty echo');
        }
        if (text_length($first) < $minimum) {
            fwrite(STDERR, "  Too short.\n");
        } elseif (strlen($first) > 72) {
            // bcrypt ignores everything after 72 bytes, so longer passwords give a false sense of strength.
            fwrite(STDERR, "  Use at most 72 bytes.\n");
        } elseif (!hash_equals($first, $second)) {
            fwrite(STDERR, "  The passwords do not match.\n");
        } else {
            return $first;
        }
    }
}

$email = Validators::email(ask('Super Administrator email'));
if ($email === null) {
    fwrite(STDERR, "That is not a valid email address.\n");
    exit(1);
}

$existing = Database::fetchOne('SELECT id, role FROM users WHERE email = :email', ['email' => $email]);

if ($reset) {
    if ($existing === null || $existing['role'] !== 'super_admin') {
        fwrite(STDERR, "No Super Administrator has that email address.\n");
        exit(1);
    }
    $hash = password_hash(askPassword(), PASSWORD_DEFAULT);
    Database::transaction(static function () use ($existing, $hash): void {
        Database::execute(
            "UPDATE users SET password_hash = :hash, status = 'active', password_changed_at = UTC_TIMESTAMP(),
                              session_version = session_version + 1
             WHERE id = :id",
            ['hash' => $hash, 'id' => $existing['id']]
        );
        Database::execute(
            'UPDATE otp_codes SET revoked_at = UTC_TIMESTAMP() WHERE user_id = :id AND consumed_at IS NULL AND revoked_at IS NULL',
            ['id' => $existing['id']]
        );
        AuditLog::record('user.password_reset_cli', 'user', (int) $existing['id'], [], null);
    });
    echo "Password updated. All existing sessions for this account have been signed out.\n";
    exit(0);
}

if ($existing !== null) {
    fwrite(STDERR, "An account with that email already exists. Use --reset to change a Super Administrator's password.\n");
    exit(1);
}
if (Database::fetchValue("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND status <> 'disabled'") > 0) {
    fwrite(STDERR, "A Super Administrator already exists (V1 supports one). Use --reset to recover that account.\n");
    exit(1);
}

$studio = Database::fetchOne('SELECT id, name FROM companies WHERE is_studio = TRUE');
$studioName = $studio === null ? ask('Studio name') : null;
$name = ask('Your name');
$phoneInput = ask('Mobile number for SMS codes (optional, e.g. 0712 345 678)', false);
$phone = $phoneInput === '' ? null : Validators::phone($phoneInput);
if ($phoneInput !== '' && $phone === null) {
    fwrite(STDERR, "That phone number is not valid. Use 07XXXXXXXX or the international +format.\n");
    exit(1);
}
$hash = password_hash(askPassword(), PASSWORD_DEFAULT);

$userId = Database::transaction(static function () use ($studio, $studioName, $name, $email, $phone, $hash): int {
    $studioId = $studio !== null
        ? (int) $studio['id']
        : Database::insert(
            "INSERT INTO companies (name, is_studio, contact_name, email, phone, status) VALUES (:name, TRUE, :contact, :email, :phone, 'active')",
            ['name' => $studioName, 'contact' => $name, 'email' => $email, 'phone' => $phone]
        );
    $userId = Database::insert(
        "INSERT INTO users (company_id, name, email, phone, password_hash, role, status, password_changed_at)
         VALUES (:company_id, :name, :email, :phone, :hash, 'super_admin', 'active', UTC_TIMESTAMP())",
        ['company_id' => $studioId, 'name' => $name, 'email' => $email, 'phone' => $phone, 'hash' => $hash]
    );
    AuditLog::record('user.created_cli', 'user', $userId, ['role' => 'super_admin'], null);
    return $userId;
});

echo "Super Administrator created (user #{$userId}). Sign in at /account/login.\n";

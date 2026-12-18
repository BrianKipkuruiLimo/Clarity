<?php

declare(strict_types=1);

if (Auth::check()) {
    redirect(User::homeFor((string) Auth::role()));
}

$error = '';
$login = '';

if (is_post()) {
    $login = post_string('login');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $accountKey = User::normaliseLogin($login);
    [$accountMax, $accountWindow] = Config::get('security.rate_limits.login_per_account');

    if (!RateLimiter::attempt('login_per_ip', client_ip())
        || RateLimiter::tooMany('login_per_account', $accountKey, $accountMax, $accountWindow)) {
        $error = 'Too many sign-in attempts. Please wait 15 minutes and try again, or ask the studio for an access code.';
    } else {
        $user = $login === '' ? null : User::findByLogin($login);
        // Verify against a dummy hash when the account does not exist, so the response time
        // does not reveal which emails and phone numbers have accounts.
        $hash = is_string($user['password_hash'] ?? null) ? $user['password_hash'] : '$2y$12$mbExthopAqO31jYIZQRmW.SKIJ.9svAwAkDPMZx0HopEtxXD5IYIS';
        $passwordCorrect = password_verify($password, $hash) && $user !== null && $user['password_hash'] !== null;

        if (!$passwordCorrect) {
            RateLimiter::hit('login_per_account', $accountKey, $accountWindow);
            $error = 'That email or phone number and password do not match.';
        } elseif ($user['status'] !== 'active') {
            $error = 'This account is not active. Please contact the studio.';
        } else {
            RateLimiter::clear('login_per_account', $accountKey);
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                Database::execute('UPDATE users SET password_hash = :hash WHERE id = :id', [
                    'hash' => password_hash($password, PASSWORD_DEFAULT),
                    'id' => $user['id'],
                ]);
            }
            Database::execute('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = :id', ['id' => $user['id']]);
            Auth::login($user);
            redirect(Auth::takeIntendedPath($user['role']));
        }
    }
}

View::start('Sign in', ['narrow' => true]);
?>
<h1 class="h2 mb-4">Sign in</h1>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endif; ?>
<form method="post" action="/account/login" novalidate>
    <?= CSRF::field() ?>
    <div class="mb-3">
        <label class="form-label" for="login">Email or phone number</label>
        <input class="form-control" id="login" name="login" value="<?= esc($login) ?>" autocomplete="username" required autofocus>
    </div>
    <div class="mb-3">
        <label class="form-label" for="password">Password</label>
        <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <button class="btn btn-primary" type="submit">Sign in</button>
</form>
<hr class="my-4">
<p class="mb-1"><strong>First time here, or forgotten your password?</strong></p>
<p>Ask the studio for an access code, then <a href="/account/access-code">enter it here</a> to set your password.</p>
<?php View::end(); ?>

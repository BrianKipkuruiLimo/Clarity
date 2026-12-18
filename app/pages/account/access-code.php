<?php

declare(strict_types=1);

// Step 1 of first sign-in and recovery (D-034, D-035): the code the administrator issued.

if (Auth::check()) {
    redirect(User::homeFor((string) Auth::role()));
}

$error = '';
$login = '';

if (is_post()) {
    $login = post_string('login');
    $code = post_string('code');

    if (!RateLimiter::attempt('access_code_per_ip', client_ip())) {
        $error = 'Too many attempts from this connection. Please wait 15 minutes and try again.';
    } else {
        $user = $login === '' ? null : User::findByLogin($login);
        $purpose = $user === null ? null : AccessCodeService::verify((int) $user['id'], $code);

        if ($purpose === null) {
            $error = 'That code is not valid for this account, or it has expired. Check the details, or ask the studio for a new code.';
        } else {
            Session::regenerate();
            $_SESSION['_password_setup'] = [
                'user_id' => (int) $user['id'],
                'purpose' => $purpose,
                'expires' => time() + (int) Config::get('security.access_code.password_window_seconds', 900),
            ];
            redirect('/account/set-password');
        }
    }
}

View::start('Enter your access code', ['narrow' => true]);
?>
<h1 class="h2">Enter your access code</h1>
<p class="text-body-secondary">The studio gives you a 6-digit code by SMS, WhatsApp or phone. It works once and expires after 24 hours.</p>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endif; ?>
<form method="post" action="/account/access-code" novalidate>
    <?= CSRF::field() ?>
    <div class="mb-3">
        <label class="form-label" for="login">Email or phone number on your account</label>
        <input class="form-control" id="login" name="login" value="<?= esc($login) ?>" autocomplete="username" required autofocus>
    </div>
    <div class="mb-3">
        <label class="form-label" for="code">Access code</label>
        <input class="form-control form-control-lg font-monospace" id="code" name="code" inputmode="numeric" autocomplete="one-time-code"
               pattern="\d{6}" maxlength="6" required>
    </div>
    <button class="btn btn-primary" type="submit">Continue</button>
    <a class="btn btn-link" href="/account/login">Back to sign in</a>
</form>
<?php View::end(); ?>

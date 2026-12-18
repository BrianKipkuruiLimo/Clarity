<?php

declare(strict_types=1);

// Step 2 of first sign-in and recovery: only reachable for a few minutes after a valid code.

$setup = $_SESSION['_password_setup'] ?? null;
if (!is_array($setup) || (int) ($setup['expires'] ?? 0) < time()) {
    unset($_SESSION['_password_setup']);
    flash('warning', 'Enter your access code first. If you already used it, ask the studio for a new one.');
    redirect('/account/access-code');
}

$user = User::find((int) $setup['user_id']);
if ($user === null || !in_array($user['status'], ['pending', 'active'], true)) {
    unset($_SESSION['_password_setup']);
    abort(403, 'This account cannot be activated. Please contact the studio.');
}

$minimum = (int) Config::get('security.password_min_length', 12);
$errors = [];

if (is_post()) {
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $lowered = strtolower($password);

    if (text_length($password) < $minimum) {
        $errors['password'] = 'Use at least ' . $minimum . ' characters.';
    } elseif (strlen($password) > 72) {
        // bcrypt ignores everything after 72 bytes, so a longer password is not actually stronger.
        $errors['password'] = 'Use at most 72 characters.';
    } elseif (in_array($lowered, array_filter([strtolower((string) $user['email']), (string) $user['phone'], strtolower($user['name'])]), true)) {
        $errors['password'] = 'Your password must not be your name, email or phone number.';
    } elseif (!hash_equals($password, $confirm)) {
        $errors['confirm_password'] = 'The two passwords do not match.';
    }

    if ($errors === []) {
        $updated = Database::transaction(static function () use ($user, $password, $setup): bool {
            // session_version changes, which signs this account out of every other browser.
            $count = Database::execute(
                "UPDATE users
                 SET password_hash = :hash, status = 'active', password_changed_at = UTC_TIMESTAMP(),
                     session_version = session_version + 1, last_login_at = UTC_TIMESTAMP()
                 WHERE id = :id AND status IN ('pending', 'active')",
                ['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $user['id']]
            );
            if ($count === 1) {
                AuditLog::record('user.password_set', 'user', (int) $user['id'], ['purpose' => $setup['purpose']], (int) $user['id']);
            }
            return $count === 1;
        });
        unset($_SESSION['_password_setup']);
        if (!$updated) {
            abort(403, 'This account cannot be activated. Please contact the studio.');
        }

        Auth::login((array) User::find((int) $user['id']));
        flash('success', $setup['purpose'] === 'recovery'
            ? 'Your new password is set. Any other devices signed in to your account have been signed out.'
            : 'Welcome! Your password is set and your account is ready.');
        redirect(User::homeFor($user['role']));
    }
}

View::start('Create your password', ['narrow' => true]);
?>
<h1 class="h2"><?= $setup['purpose'] === 'recovery' ? 'Choose a new password' : 'Create your password' ?></h1>
<p class="text-body-secondary">Account: <strong><?= esc($user['name']) ?></strong>. Use at least <?= $minimum ?> characters; a short sentence is easy to remember and hard to guess.</p>
<form method="post" action="/account/set-password" novalidate>
    <?= CSRF::field() ?>
    <input type="text" name="username" value="<?= esc((string) ($user['email'] ?? $user['phone'])) ?>" autocomplete="username" hidden>
    <div class="mb-3">
        <label class="form-label" for="password">New password</label>
        <input class="form-control<?= invalid_class($errors, 'password') ?>" id="password" name="password" type="password"
               minlength="<?= $minimum ?>" maxlength="72" autocomplete="new-password" required autofocus>
        <?= field_error($errors, 'password') ?>
    </div>
    <div class="mb-3">
        <label class="form-label" for="confirm_password">Repeat the password</label>
        <input class="form-control<?= invalid_class($errors, 'confirm_password') ?>" id="confirm_password" name="confirm_password"
               type="password" maxlength="72" autocomplete="new-password" required>
        <?= field_error($errors, 'confirm_password') ?>
    </div>
    <button class="btn btn-primary" type="submit">Save password and sign in</button>
</form>
<?php View::end(); ?>

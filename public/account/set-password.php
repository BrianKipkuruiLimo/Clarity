<?php
$error = '';
$userId = (int) ($_SESSION['otp_verified_user_id'] ?? 0);
if ($userId === 0) redirect('/account/otp-login');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    if (strlen($password) < 12 || $password !== $confirm) {
        $error = 'Use at least 12 characters and matching passwords.';
    } else {
        $stmt = Database::connection()->prepare('UPDATE users SET password_hash = :password_hash, status = :status, updated_at = UTC_TIMESTAMP() WHERE id = :id');
        $stmt->execute(['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'status' => 'active', 'id' => $userId]);
        $lookup = Database::connection()->prepare('SELECT id, company_id, name, role FROM users WHERE id = :id');
        $lookup->execute(['id' => $userId]);
        $user = $lookup->fetch();
        unset($_SESSION['otp_verified_user_id']);
        Auth::login($user);
        redirect('/account/dashboard');
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Set Password</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5" style="max-width:480px"><h1>Create permanent password</h1>
<?php if ($error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>">
<label class="form-label" for="password">Password</label><input class="form-control mb-3" id="password" name="password" type="password" minlength="12" required>
<label class="form-label" for="confirm_password">Confirm password</label><input class="form-control mb-3" id="confirm_password" name="confirm_password" type="password" minlength="12" required>
<button class="btn btn-primary">Create password</button></form></main></body></html>

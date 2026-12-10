<?php
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $stmt = Database::connection()->prepare(
        'SELECT id, company_id, name, role, password_hash, status FROM users WHERE email = :email LIMIT 1'
    );
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'active' || !is_string($user['password_hash']) || !password_verify($password, $user['password_hash'])) {
        $error = 'Invalid credentials.';
    } else {
        Auth::login($user);
        $pdo = Database::connection();
        $update = $pdo->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE id = :id');
        $update->execute(['id' => $user['id']]);
        redirect($user['role'] === 'client' ? '/account/dashboard' : '/admin/dashboard');
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Client Login</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5" style="max-width:480px"><h1>Client login</h1>
<?php if ($error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endif; ?>
<form method="post" action="/account/login">
<input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>">
<label class="form-label" for="email">Email</label><input class="form-control mb-3" id="email" name="email" type="email" required>
<label class="form-label" for="password">Password</label><input class="form-control mb-3" id="password" name="password" type="password" required>
<button class="btn btn-primary">Login</button><a class="ms-3" href="/account/otp-login">First-time or temporary login</a>
</form></main></body></html>

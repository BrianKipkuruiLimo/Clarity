<?php
require_once dirname(__DIR__, 2) . '/app/services/OTPService.php';
require_once dirname(__DIR__, 2) . '/app/services/SmsService.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $code = trim((string) ($_POST['code'] ?? ''));
    $stmt = Database::connection()->prepare('SELECT id, phone, status FROM users WHERE phone = :phone LIMIT 1');
    $stmt->execute(['phone' => $phone]);
    $user = $stmt->fetch();
    if (!$user) {
        $error = 'Account not found.';
    } elseif ($code === '') {
        $newCode = OTPService::issue((int) $user['id'], $phone);
        SmsService::send($phone, 'Your Clarity Media Place verification code is ' . $newCode);
    } elseif (OTPService::verify((int) $user['id'], $code)) {
        $_SESSION['otp_verified_user_id'] = (int) $user['id'];
        redirect('/account/set-password');
    } else {
        $error = 'Invalid or expired code.';
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>OTP Login</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5" style="max-width:480px"><h1>Verification login</h1>
<?php if ($error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>">
<label class="form-label" for="phone">Phone</label><input class="form-control mb-3" id="phone" name="phone" type="tel" required>
<label class="form-label" for="code">Verification code</label><input class="form-control mb-3" id="code" name="code" maxlength="6" inputmode="numeric">
<button class="btn btn-primary">Send or verify code</button></form></main></body></html>

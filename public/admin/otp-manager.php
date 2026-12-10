<?php Auth::requireRole(['super_admin']);
require_once dirname(__DIR__, 2) . '/app/services/OTPService.php';
require_once dirname(__DIR__, 2) . '/app/services/SmsService.php';
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $phone = trim((string) ($_POST['phone'] ?? ''));
    if ($userId && $phone !== '') {
        $code = OTPService::issue((int) $userId, $phone);
        $sent = SmsService::send($phone, 'Your Clarity Media Place verification code is ' . $code);
    }
}
$users = Database::connection()->query("SELECT id, name, phone FROM users WHERE status = 'pending' AND phone IS NOT NULL ORDER BY name")->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>OTP Manager</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Administrator OTP manager</h1><?php if ($sent): ?><div class="alert alert-success">Verification code sent.</div><?php endif; ?><?php foreach ($users as $user): ?><form method="post" class="card mb-3"><div class="card-body"><h2 class="h5"><?= esc($user['name']) ?></h2><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>"><input type="hidden" name="phone" value="<?= esc((string) $user['phone']) ?>"><button class="btn btn-primary">Issue SMS code</button></div></form><?php endforeach; ?></main></body></html>

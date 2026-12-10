<?php Auth::requireRole(['super_admin']);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    if ($name === '' || ($email === '' && $phone === '')) {
        $error = 'Name and one contact method are required.';
    } else {
        $stmt = Database::connection()->prepare(
            'INSERT INTO users (company_id, name, email, phone, role, status)
             VALUES ((SELECT id FROM companies WHERE is_studio = 1 LIMIT 1), :name, :email, :phone, :role, :status)'
        );
        $stmt->execute(['name' => $name, 'email' => $email ?: null, 'phone' => $phone ?: null, 'role' => 'designer', 'status' => 'pending']);
    }
}
$designers = Database::connection()->query("SELECT id, name, email, phone, status FROM users WHERE role = 'designer' ORDER BY name")->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Designers</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Designer accounts</h1><?php if ($error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endif; ?>
<form method="post" class="row g-2 mb-4"><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>"><div class="col-md-4"><input class="form-control" name="name" placeholder="Name" required></div><div class="col-md-3"><input class="form-control" name="email" type="email" placeholder="Email"></div><div class="col-md-3"><input class="form-control" name="phone" type="tel" placeholder="Phone"></div><div class="col-md-2"><button class="btn btn-primary">Add designer</button></div></form>
<?php foreach ($designers as $designer): ?><p><?= esc($designer['name']) ?> — <?= esc((string) ($designer['email'] ?: $designer['phone'])) ?></p><?php endforeach; ?></main></body></html>

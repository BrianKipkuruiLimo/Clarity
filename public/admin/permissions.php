<?php Auth::requireRole(['super_admin']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $designerId = filter_var($_POST['designer_id'] ?? null, FILTER_VALIDATE_INT);
    $permission = (string) ($_POST['permission'] ?? '');
    $allowed = ['create','edit','approve','upload','manage_payments','manage_gallery'];
    if ($designerId && in_array($permission, $allowed, true)) {
        $stmt = Database::connection()->prepare(
            'INSERT IGNORE INTO user_permissions (user_id, permission, granted_by) VALUES (:user_id, :permission, :granted_by)'
        );
        $stmt->execute(['user_id' => $designerId, 'permission' => $permission, 'granted_by' => Auth::user()['id']]);
    }
}
$designers = Database::connection()->query("SELECT id, name FROM users WHERE role = 'designer' ORDER BY name")->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Designer Permissions</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Designer permissions</h1><form method="post" class="row g-2"><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>"><div class="col-md-4"><select class="form-select" name="designer_id"><?php foreach ($designers as $designer): ?><option value="<?= (int) $designer['id'] ?>"><?= esc($designer['name']) ?></option><?php endforeach; ?></select></div><div class="col-md-4"><select class="form-select" name="permission"><option value="create">Create</option><option value="edit">Edit</option><option value="approve">Approve</option><option value="upload">Upload</option><option value="manage_payments">Manage payments</option><option value="manage_gallery">Manage gallery</option></select></div><div class="col-md-4"><button class="btn btn-primary">Grant permission</button></div></form></main></body></html>

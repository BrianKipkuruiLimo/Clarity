<?php Auth::requireRole(['super_admin','designer']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $id = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
    $status = $_POST['status'] ?? '';
    if ($id && in_array($status, ['approved','rejected'], true)) {
        $stmt = Database::connection()->prepare('UPDATE download_requests SET status = :status, reviewed_by = :reviewer, reviewed_at = UTC_TIMESTAMP() WHERE id = :id');
        $stmt->execute(['status' => $status, 'reviewer' => Auth::user()['id'], 'id' => $id]);
    }
}
$requests = Database::connection()->query('SELECT id, client_user_id, project_asset_id, status, created_at FROM download_requests ORDER BY created_at DESC')->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>File Requests</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Historical file download requests</h1><?php foreach ($requests as $request): ?><form method="post" class="card mb-3"><div class="card-body"><p>Request #<?= (int) $request['id'] ?> — <?= esc($request['status']) ?></p><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>"><input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>"><button class="btn btn-success" name="status" value="approved">Approve</button> <button class="btn btn-danger" name="status" value="rejected">Reject</button></div></form><?php endforeach; ?></main></body></html>

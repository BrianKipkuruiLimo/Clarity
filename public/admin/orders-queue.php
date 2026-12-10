<?php Auth::requireRole(['super_admin','designer']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    $status = (string) ($_POST['status'] ?? '');
    $allowed = ['order_received','brief_under_review','quotation_sent','awaiting_approval_payment','design_in_progress','draft_submitted','revision_requested','client_approval','production_printing','completed_delivered'];
    if ($orderId && in_array($status, $allowed, true)) {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        $update = $pdo->prepare('UPDATE orders SET status = :status, updated_at = UTC_TIMESTAMP() WHERE id = :id');
        $update->execute(['status' => $status, 'id' => $orderId]);
        $history = $pdo->prepare('INSERT INTO order_status_history (order_id, status, changed_by) VALUES (:order_id, :status, :changed_by)');
        $history->execute(['order_id' => $orderId, 'status' => $status, 'changed_by' => Auth::user()['id']]);
        $pdo->commit();
    }
}
$orders = Database::connection()->query('SELECT o.id, o.status, o.brief, c.name AS company_name FROM orders o JOIN companies c ON c.id = o.company_id ORDER BY o.created_at DESC')->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Orders</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Orders queue</h1><?php foreach ($orders as $order): ?><article class="card mb-3"><div class="card-body"><h2 class="h5"><?= esc($order['company_name']) ?> — #<?= (int) $order['id'] ?></h2><p><?= esc((string) $order['brief']) ?></p><form method="post" class="d-flex gap-2"><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><select class="form-select" name="status"><option><?= esc($order['status']) ?></option><option value="brief_under_review">Brief under review</option><option value="quotation_sent">Quotation sent</option><option value="awaiting_approval_payment">Awaiting approval/payment</option><option value="design_in_progress">Design in progress</option><option value="draft_submitted">Draft submitted</option><option value="revision_requested">Revision requested</option><option value="client_approval">Client approval</option><option value="production_printing">Production/printing</option><option value="completed_delivered">Completed/delivered</option></select><button class="btn btn-primary">Update</button></form></div></article><?php endforeach; ?></main></body></html>

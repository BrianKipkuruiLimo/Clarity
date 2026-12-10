<?php Auth::requireRole(['super_admin','designer']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    $companyId = filter_var($_POST['company_id'] ?? null, FILTER_VALIDATE_INT);
    $amount = (string) ($_POST['amount'] ?? '');
    $method = trim((string) ($_POST['method'] ?? ''));
    $reference = trim((string) ($_POST['reference'] ?? ''));
    if ($orderId && $companyId && is_numeric($amount) && $method !== '') {
        $stmt = Database::connection()->prepare(
            'INSERT INTO payments (order_id, company_id, amount, payment_date, method, reference, recorded_by)
             VALUES (:order_id, :company_id, :amount, UTC_TIMESTAMP(), :method, :reference, :recorded_by)'
        );
        $stmt->execute(['order_id' => $orderId, 'company_id' => $companyId, 'amount' => $amount, 'method' => $method, 'reference' => $reference, 'recorded_by' => Auth::user()['id']]);
    }
}
$payments = Database::connection()->query('SELECT p.id, p.amount, p.payment_date, p.method, c.name AS company_name FROM payments p JOIN companies c ON c.id = p.company_id ORDER BY p.payment_date DESC')->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Payments</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Manual payments</h1><form method="post" class="row g-2 mb-4"><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>"><div class="col-md-2"><input class="form-control" name="order_id" type="number" min="1" placeholder="Order ID" required></div><div class="col-md-2"><input class="form-control" name="company_id" type="number" min="1" placeholder="Company ID" required></div><div class="col-md-2"><input class="form-control" name="amount" type="number" step="0.01" min="0" placeholder="Amount" required></div><div class="col-md-2"><input class="form-control" name="method" placeholder="Method" required></div><div class="col-md-2"><input class="form-control" name="reference" placeholder="Reference"></div><div class="col-md-2"><button class="btn btn-primary">Record</button></div></form>
<?php foreach ($payments as $payment): ?><p><?= esc($payment['company_name']) ?>: <?= esc((string) $payment['amount']) ?> via <?= esc($payment['method']) ?></p><?php endforeach; ?></main></body></html>

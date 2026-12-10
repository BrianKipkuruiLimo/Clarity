<?php Auth::requireRole(['super_admin','designer']);
require_once dirname(__DIR__, 2) . '/app/services/QuotationService.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $quotationId = filter_var($_POST['quotation_id'] ?? null, FILTER_VALIDATE_INT);
    $amount = (string) ($_POST['amount'] ?? '');
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if ($quotationId && is_numeric($amount) && (float) $amount >= 0) {
        QuotationService::revise((int) $quotationId, $amount, $notes, Auth::user()['id']);
    }
}
$quotations = Database::connection()->query('SELECT id, order_id, status, initial_amount, final_agreed_amount FROM quotations ORDER BY created_at DESC')->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Quotations</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Quotation manager</h1><?php foreach ($quotations as $quotation): ?><article class="card mb-3"><div class="card-body"><h2 class="h5">Quotation #<?= (int) $quotation['id'] ?> — <?= esc($quotation['status']) ?></h2><p>Initial: <?= esc((string) $quotation['initial_amount']) ?></p><form method="post" class="row g-2"><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>"><input type="hidden" name="quotation_id" value="<?= (int) $quotation['id'] ?>"><div class="col-md-3"><input class="form-control" name="amount" type="number" step="0.01" min="0" required></div><div class="col-md-6"><input class="form-control" name="notes" placeholder="Revision notes"></div><div class="col-md-3"><button class="btn btn-primary">Revise</button></div></form></div></article><?php endforeach; ?></main></body></html>

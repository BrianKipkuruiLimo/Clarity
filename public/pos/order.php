<?php
$error = '';
$referenceId = filter_input(INPUT_GET, 'reference', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    Auth::requireRole(['client']);
    $brief = trim((string) ($_POST['brief'] ?? ''));
    $orderType = ($_POST['order_type'] ?? 'quotation') === 'direct' ? 'direct' : 'quotation';
    $reference = filter_var($_POST['reference_project_id'] ?? null, FILTER_VALIDATE_INT);
    if ($brief === '') {
        $error = 'A brief is required.';
    } else {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare(
                'INSERT INTO orders (company_id, client_user_id, reference_project_id, order_type, brief)
                 VALUES (:company_id, :client_user_id, :reference_project_id, :order_type, :brief)'
            );
            $insert->execute([
                'company_id' => Auth::user()['company_id'],
                'client_user_id' => Auth::user()['id'],
                'reference_project_id' => $reference ?: null,
                'order_type' => $orderType,
                'brief' => $brief,
            ]);
            $orderId = (int) $pdo->lastInsertId();
            $history = $pdo->prepare(
                'INSERT INTO order_status_history (order_id, status, changed_by, note)
                 VALUES (:order_id, :status, :changed_by, :note)'
            );
            $history->execute(['order_id' => $orderId, 'status' => 'order_received', 'changed_by' => Auth::user()['id'], 'note' => 'Order submitted']);
            $pdo->commit();
            redirect('/account/dashboard');
        } catch (Throwable $errorDetail) {
            $pdo->rollBack();
            $error = 'Unable to submit the order.';
        }
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Submit Order</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5" style="max-width:680px"><h1>Submit an order or quotation request</h1>
<?php if ($error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>">
<input type="hidden" name="reference_project_id" value="<?= esc((string) ($referenceId ?: '')) ?>">
<label class="form-label" for="order_type">Request type</label><select class="form-select mb-3" id="order_type" name="order_type"><option value="quotation">Quotation request</option><option value="direct">Direct order</option></select>
<label class="form-label" for="brief">Brief</label><textarea class="form-control mb-3" id="brief" name="brief" rows="7" required></textarea>
<button class="btn btn-primary">Submit</button></form></main></body></html>

<?php

declare(strict_types=1);

Auth::requireStaff();

$tab = query_string('tab') === 'outstanding' ? 'outstanding' : 'payments';
$status = Validators::oneOf(query_string('status'), ['confirmed', 'voided']);
$method = Validators::oneOf(query_string('method'), array_keys(Payment::METHODS));
$from = Validators::date(query_string('from'));
$to = Validators::date(query_string('to'));
$payments = $tab === 'payments' ? Payment::adminList($status, $method, $from, $to) : [];
$outstanding = $tab === 'outstanding' ? Payment::outstandingOrders() : [];
$totalCents = 0;
foreach ($payments as $payment) {
    if ($payment['status'] === 'confirmed') {
        $totalCents += amount_to_cents((string) $payment['amount']);
    }
}

View::start('Payments', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2">Payments</h1>
<p class="text-body-secondary small">Payments are recorded on each order's page. This list is for looking up and checking them.</p>
<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link<?= $tab === 'payments' ? ' active" aria-current="page' : '' ?>" href="/admin/payments">Payments received</a></li>
    <li class="nav-item"><a class="nav-link<?= $tab === 'outstanding' ? ' active" aria-current="page' : '' ?>" href="/admin/payments?tab=outstanding">Balances due</a></li>
</ul>
<?php if ($tab === 'payments'): ?>
    <form method="get" action="/admin/payments" class="row g-2 align-items-end mb-3">
        <div class="col-6 col-md-2"><label class="form-label small" for="from">From</label><input class="form-control form-control-sm" type="date" id="from" name="from" value="<?= esc((string) $from) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small" for="to">To</label><input class="form-control form-control-sm" type="date" id="to" name="to" value="<?= esc((string) $to) ?>"></div>
        <div class="col-6 col-md-3"><label class="form-label small" for="method">Method</label>
            <select class="form-select form-select-sm" id="method" name="method"><option value="">All</option>
                <?php foreach (Payment::METHODS as $key => $text): ?><option value="<?= esc($key) ?>"<?= $method === $key ? ' selected' : '' ?>><?= esc($text) ?></option><?php endforeach; ?>
            </select></div>
        <div class="col-6 col-md-2"><label class="form-label small" for="status">Status</label>
            <select class="form-select form-select-sm" id="status" name="status"><option value="">All</option>
                <option value="confirmed"<?= $status === 'confirmed' ? ' selected' : '' ?>>Confirmed</option>
                <option value="voided"<?= $status === 'voided' ? ' selected' : '' ?>>Voided</option>
            </select></div>
        <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Filter</button></div>
    </form>
    <p class="fw-semibold">Confirmed total shown: <?= esc(money(cents_to_amount($totalCents))) ?></p>
    <div class="table-responsive">
        <table class="table align-middle small">
            <thead><tr><th scope="col">Receipt</th><th scope="col">Paid on</th><th scope="col">Client</th><th scope="col">Order</th><th scope="col">Method</th><th scope="col">Reference</th><th scope="col" class="text-end">Amount</th></tr></thead>
            <tbody>
            <?php if ($payments === []): ?><tr><td colspan="7" class="text-center text-body-secondary py-4">No payments match.</td></tr><?php endif; ?>
            <?php foreach ($payments as $payment): ?>
                <tr class="<?= $payment['status'] === 'voided' ? 'text-body-secondary' : '' ?>">
                    <td><a href="/admin/payments/receipt?id=<?= (int) $payment['id'] ?>"><?= esc(Payment::receiptNumber($payment)) ?></a><?= $payment['status'] === 'voided' ? ' <span class="badge text-bg-secondary">Voided</span>' : '' ?></td>
                    <td><?= esc(format_date($payment['paid_on'])) ?></td>
                    <td><?= esc($payment['company_name']) ?></td>
                    <td><a href="/admin/orders/view?id=<?= (int) $payment['order_id'] ?>"><?= esc(Order::reference((int) $payment['order_id'])) ?></a></td>
                    <td><?= esc(Payment::methodLabel($payment['method'])) ?></td>
                    <td class="font-monospace"><?= esc((string) ($payment['reference'] ?? '')) ?></td>
                    <td class="text-end<?= $payment['status'] === 'voided' ? ' text-decoration-line-through' : '' ?>"><?= esc(money($payment['amount'], $payment['currency'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle small">
            <thead><tr><th scope="col">Order</th><th scope="col">Client</th><th scope="col">Stage</th><th scope="col" class="text-end">Total</th><th scope="col" class="text-end">Paid</th><th scope="col" class="text-end">Balance</th></tr></thead>
            <tbody>
            <?php if ($outstanding === []): ?><tr><td colspan="6" class="text-center text-body-secondary py-4">Nothing outstanding.</td></tr><?php endif; ?>
            <?php foreach ($outstanding as $row): ?>
                <tr>
                    <td><a href="/admin/orders/view?id=<?= (int) $row['id'] ?>"><?= esc(Order::reference((int) $row['id'])) ?></a> <?= esc($row['title']) ?></td>
                    <td><?= esc($row['company_name']) ?></td>
                    <td><?= esc(Order::statusLabel($row['status'])) ?></td>
                    <td class="text-end"><?= esc(money($row['agreed_amount'], $row['currency'])) ?></td>
                    <td class="text-end"><?= esc(money($row['paid'], $row['currency'])) ?></td>
                    <td class="text-end fw-semibold"><?= esc(money($row['balance'], $row['currency'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php View::end(); ?>

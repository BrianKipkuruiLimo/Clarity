<?php

declare(strict_types=1);

Auth::requireClient();

$companyId = (int) Auth::companyId();
$payments = Database::fetchAll(
    'SELECT p.id, p.order_id, p.amount, p.currency, p.paid_on, p.method, p.reference, p.status, p.created_at, o.title AS order_title
     FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.company_id = :company_id ORDER BY p.paid_on DESC, p.id DESC',
    ['company_id' => $companyId]
);
$outstanding = Payment::outstandingOrders($companyId);

View::start('Payments', ['area' => 'account']);
View::partial('account-nav');
?>
<h1 class="h2">Payments</h1>
<?php if ($outstanding !== []): ?>
    <section class="card mb-4" aria-labelledby="owed-heading"><div class="card-body">
        <h2 class="h5" id="owed-heading">Balances due</h2>
        <table class="table table-sm mb-0">
            <thead><tr><th scope="col">Order</th><th scope="col" class="text-end">Total</th><th scope="col" class="text-end">Paid</th><th scope="col" class="text-end">Balance</th></tr></thead>
            <tbody>
            <?php foreach ($outstanding as $row): ?>
                <tr><td><?= esc($row['title']) ?> <span class="small text-body-secondary"><?= esc(Order::reference((int) $row['id'])) ?></span></td>
                    <td class="text-end"><?= esc(money($row['agreed_amount'], $row['currency'])) ?></td>
                    <td class="text-end"><?= esc(money($row['paid'], $row['currency'])) ?></td>
                    <td class="text-end fw-semibold"><?= esc(money($row['balance'], $row['currency'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div></section>
<?php endif; ?>
<h2 class="h5">Payment history</h2>
<?php if ($payments === []): ?><p class="text-body-secondary">No payments recorded yet.</p><?php else: ?>
<div class="table-responsive">
    <table class="table align-middle">
        <thead><tr><th scope="col">Receipt</th><th scope="col">Date</th><th scope="col">Order</th><th scope="col">Method</th><th scope="col" class="text-end">Amount</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $payment): ?>
            <tr class="<?= $payment['status'] === 'voided' ? 'text-body-secondary' : '' ?>">
                <td><a href="/account/receipt?id=<?= (int) $payment['id'] ?>"><?= esc(Payment::receiptNumber($payment)) ?></a><?= $payment['status'] === 'voided' ? ' <span class="badge text-bg-secondary">Voided</span>' : '' ?></td>
                <td><?= esc(format_date($payment['paid_on'])) ?></td>
                <td><?= esc($payment['order_title']) ?></td>
                <td><?= esc(Payment::methodLabel($payment['method'])) ?><?= $payment['reference'] !== null ? ' · ' . esc($payment['reference']) : '' ?></td>
                <td class="text-end<?= $payment['status'] === 'voided' ? ' text-decoration-line-through' : '' ?>"><?= esc(money($payment['amount'], $payment['currency'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<p class="small text-body-secondary">Payments are recorded by the studio when they receive your money. If something looks wrong, contact the studio.</p>
<?php View::end(); ?>

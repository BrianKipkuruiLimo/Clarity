<?php

declare(strict_types=1);

Auth::requireClient();

$orders = Database::fetchAll(
    "SELECT o.id, o.title, o.status, o.order_type, o.agreed_amount, o.currency, o.created_at,
            COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.order_id = o.id AND p.status = 'confirmed'), 0) AS paid,
            q.status AS quotation_status
     FROM orders o LEFT JOIN quotations q ON q.order_id = o.id
     WHERE o.company_id = :company_id ORDER BY o.created_at DESC",
    ['company_id' => (int) Auth::companyId()]
);

View::start('My orders', ['area' => 'account']);
View::partial('account-nav');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h2 mb-0">My orders</h1>
    <a class="btn btn-primary" href="/pos/catalog">Start a new order</a>
</div>
<?php if ($orders === []): ?>
    <p>No orders yet. <a href="/pos/catalog">Browse our services</a> to get started.</p>
<?php else: ?>
<div class="list-group">
    <?php foreach ($orders as $order): ?>
        <a class="list-group-item list-group-item-action" href="/account/orders/view?id=<?= (int) $order['id'] ?>">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <p class="fw-semibold mb-1"><?= esc($order['title']) ?></p>
                    <p class="small text-body-secondary mb-0"><?= esc(Order::reference((int) $order['id'])) ?> · <?= esc(format_date($order['created_at'])) ?></p>
                </div>
                <div class="text-md-end small">
                    <span class="badge text-bg-primary"><?= esc(Order::statusLabel($order['status'])) ?></span>
                    <?php if ($order['quotation_status'] === 'sent'): ?><span class="badge text-bg-warning">Quotation waiting for you</span><?php endif; ?>
                    <?php if ($order['agreed_amount'] !== null): ?>
                        <p class="mb-0 mt-1"><?= esc(money($order['agreed_amount'], $order['currency'])) ?> · paid <?= esc(money((string) $order['paid'], $order['currency'])) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php View::end(); ?>

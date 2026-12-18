<?php

declare(strict_types=1);

Auth::requireStaff();

$status = Validators::oneOf(query_string('status'), array_keys(Order::STATUSES));
$type = Validators::oneOf(query_string('type'), ['direct', 'quotation']);
$orders = Order::adminList($status, $type);
$counts = Database::fetchAll('SELECT status, COUNT(*) AS total FROM orders GROUP BY status');
$counts = array_column($counts, 'total', 'status');

View::start('Orders', ['area' => 'admin']);
View::partial('admin-nav');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h1 class="h2 mb-0">Orders and quotation requests</h1>
    <?php if (Auth::can('manage_orders')): ?><a class="btn btn-primary" href="/admin/orders/new">New order for a client</a><?php endif; ?>
</div>
<form method="get" action="/admin/orders" class="row g-2 align-items-end mb-3">
    <div class="col-sm-5 col-md-4">
        <label class="form-label small" for="status">Stage</label>
        <select class="form-select form-select-sm" id="status" name="status">
            <option value="">All stages</option>
            <?php foreach (Order::STATUSES as $key => $text): ?>
                <option value="<?= esc($key) ?>"<?= $status === $key ? ' selected' : '' ?>><?= esc($text) ?> (<?= (int) ($counts[$key] ?? 0) ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-sm-4 col-md-3">
        <label class="form-label small" for="type">Type</label>
        <select class="form-select form-select-sm" id="type" name="type">
            <option value="">Orders and quotations</option>
            <option value="direct"<?= $type === 'direct' ? ' selected' : '' ?>>Direct orders</option>
            <option value="quotation"<?= $type === 'quotation' ? ' selected' : '' ?>>Quotation requests</option>
        </select>
    </div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Filter</button></div>
</form>
<div class="table-responsive">
    <table class="table align-middle">
        <thead><tr>
            <th scope="col">Reference</th><th scope="col">Title</th><th scope="col">Client</th><th scope="col">Type</th>
            <th scope="col">Stage</th><th scope="col">Agreed amount</th><th scope="col">Received</th>
        </tr></thead>
        <tbody>
        <?php if ($orders === []): ?>
            <tr><td colspan="7" class="text-center text-body-secondary py-4">No orders here.</td></tr>
        <?php endif; ?>
        <?php foreach ($orders as $order): ?>
            <tr>
                <td><a href="/admin/orders/view?id=<?= (int) $order['id'] ?>"><?= esc(Order::reference((int) $order['id'])) ?></a></td>
                <td><?= esc($order['title']) ?></td>
                <td><?= esc($order['company_name']) ?><?= $order['company_status'] === 'unverified' ? ' <span class="badge text-bg-warning">New visitor</span>' : '' ?></td>
                <td><?= $order['order_type'] === 'direct' ? 'Direct order' : 'Quotation' ?></td>
                <td><?= esc(Order::statusLabel($order['status'])) ?></td>
                <td><?= esc(money($order['agreed_amount'], $order['currency'])) ?></td>
                <td><?= esc(format_datetime($order['created_at'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php View::end(); ?>

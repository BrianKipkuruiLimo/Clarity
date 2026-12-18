<?php

declare(strict_types=1);

Auth::requireStaff();

$counts = Database::fetchOne(
    "SELECT SUM(role = 'client' AND status = 'pending') AS pending_clients,
            SUM(role = 'client' AND status = 'active') AS active_clients,
            SUM(role = 'designer' AND status <> 'disabled') AS designers
     FROM users"
);
$newOrders = (int) Database::fetchValue("SELECT COUNT(*) FROM orders WHERE status = 'order_received'");
$pendingReviews = (int) Database::fetchValue("SELECT COUNT(*) FROM reviews WHERE status = 'pending'");
$failedEmails = NotificationService::failedCount();
$pendingDownloads = (int) Database::fetchValue("SELECT COUNT(*) FROM download_requests WHERE status = 'pending'");
$granted = Auth::isSuperAdmin() ? [] : array_values(array_filter(
    array_keys(Permissions::LABELS),
    static fn (string $permission): bool => Auth::can($permission)
));

View::start('Studio overview', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2 mb-4">Studio overview</h1>
<?php if ($failedEmails > 0 || $pendingReviews > 0 || $pendingDownloads > 0): ?>
    <div class="alert alert-warning d-flex flex-wrap gap-3">
        <?php if ($failedEmails > 0): ?><a href="/admin/notifications?status=failed"><?= $failedEmails ?> email<?= $failedEmails === 1 ? '' : 's' ?> could not be sent</a><?php endif; ?>
        <?php if ($pendingDownloads > 0): ?><a href="/admin/download-requests"><?= $pendingDownloads ?> download request<?= $pendingDownloads === 1 ? '' : 's' ?> waiting</a><?php endif; ?>
        <?php if ($pendingReviews > 0): ?><a href="/admin/reviews?status=pending"><?= $pendingReviews ?> review<?= $pendingReviews === 1 ? '' : 's' ?> to moderate</a><?php endif; ?>
    </div>
<?php endif; ?>
<div class="row g-3">
    <div class="col-sm-6 col-lg-3"><a class="card text-decoration-none h-100" href="/admin/orders?status=order_received"><div class="card-body">
        <div class="display-6"><?= $newOrders ?></div><div class="text-body-secondary">New orders and requests</div>
    </div></a></div>
    <div class="col-sm-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="display-6"><?= (int) $counts['active_clients'] ?></div><div class="text-body-secondary">Active client accounts</div>
    </div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="display-6"><?= (int) $counts['pending_clients'] ?></div><div class="text-body-secondary">Clients waiting for an access code</div>
    </div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="display-6"><?= (int) $counts['designers'] ?></div><div class="text-body-secondary">Designer accounts</div>
    </div></div></div>
</div>

<?php if (!Auth::isSuperAdmin()): ?>
    <section class="mt-4">
        <h2 class="h5">Your permissions</h2>
        <p class="text-body-secondary">You can view all projects and orders. The Super Administrator has also allowed you to:</p>
        <?php if ($granted === []): ?>
            <p>Nothing else yet: your account is view-only.</p>
        <?php else: ?>
            <ul><?php foreach ($granted as $permission): ?><li><?= esc(Permissions::LABELS[$permission]) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php View::end(); ?>

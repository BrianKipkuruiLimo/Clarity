<?php

declare(strict_types=1);

// Outgoing email log (D-037). Every designer can see it, as they can see every order;
// retrying needs manage_orders because it contacts clients.
Auth::requireStaff();
$canRetry = Auth::can('manage_orders');

if (is_post()) {
    if (!$canRetry) {
        abort(403, 'You do not have permission to resend messages.');
    }
    $ids = post_string('action') === 'retry_all'
        ? array_map('intval', array_column(Database::fetchAll("SELECT id FROM notifications WHERE status = 'failed' ORDER BY id LIMIT 100"), 'id'))
        : array_filter([post_id('notification_id')]);
    if ($ids === []) {
        flash('info', 'Nothing to resend.');
    } else {
        [$sent, $failed] = NotificationService::retry($ids, (int) Auth::id());
        flash($failed === 0 ? 'success' : 'warning', $sent . ' sent' . ($failed > 0 ? ', ' . $failed . ' still failing. Check the error shown.' : '.'));
    }
    redirect('/admin/notifications?status=' . rawurlencode(post_string('return_status')));
}

$status = in_array(query_string('status'), ['pending', 'sent', 'failed'], true) ? query_string('status') : null;
$rows = NotificationService::adminList($status);
$failedCount = NotificationService::failedCount();
$badge = ['pending' => 'secondary', 'sent' => 'success', 'failed' => 'danger'];

View::start('Notifications', ['area' => 'admin']);
View::partial('admin-nav');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h1 class="h2 mb-0">Email notifications</h1>
    <?php if ($canRetry && $failedCount > 0): ?>
        <form method="post" action="/admin/notifications"><?= CSRF::field() ?><input type="hidden" name="return_status" value="failed">
            <button class="btn btn-outline-primary" name="action" value="retry_all">Resend failed (<?= $failedCount ?>)</button></form>
    <?php endif; ?>
</div>
<p class="text-body-secondary small">Automatic emails to clients and the studio (D-037). Messages that could not be sent stay here to be resent.
    <?= Mailer::isConfigured() ? '' : '<strong>Email sending is not configured yet</strong> (SMTP settings), so every message fails until it is.' ?></p>
<ul class="nav nav-tabs mb-3">
    <?php foreach ([null => 'All', 'failed' => 'Failed', 'pending' => 'Pending', 'sent' => 'Sent'] as $key => $text): ?>
        <li class="nav-item"><a class="nav-link<?= $status === ($key ?: null) ? ' active' : '' ?>" href="/admin/notifications<?= $key ? '?status=' . $key : '' ?>"><?= esc($text) ?><?= $key === 'failed' && $failedCount > 0 ? ' <span class="badge text-bg-danger">' . $failedCount . '</span>' : '' ?></a></li>
    <?php endforeach; ?>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle small">
    <thead><tr><th scope="col">When</th><th scope="col">To</th><th scope="col">Event</th><th scope="col">Subject</th><th scope="col">Status</th><th scope="col"></th></tr></thead>
    <tbody>
    <?php if ($rows === []): ?><tr><td colspan="6" class="text-center text-body-secondary py-4">No messages.</td></tr><?php endif; ?>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td class="text-nowrap"><?= esc(format_datetime($row['created_at'])) ?></td>
            <td><?= esc($row['recipient']) ?><?= $row['user_name'] ? '<br><span class="text-body-secondary">' . esc($row['user_name']) . '</span>' : '' ?></td>
            <td><?= esc(NotificationService::EVENTS[$row['event']] ?? $row['event']) ?><?= $row['order_id'] ? '<br><a href="/admin/orders/view?id=' . (int) $row['order_id'] . '">' . esc(Order::reference((int) $row['order_id'])) . '</a>' : '' ?></td>
            <td><details><summary><?= esc((string) $row['subject']) ?></summary><pre class="small mt-2 mb-0" style="white-space:pre-wrap"><?= esc($row['body']) ?></pre></details></td>
            <td><span class="badge text-bg-<?= $badge[$row['status']] ?>"><?= esc(label($row['status'])) ?></span>
                <?= (int) $row['attempts'] > 1 ? '<br>' . (int) $row['attempts'] . ' attempts' : '' ?>
                <?= $row['status'] === 'failed' && $row['last_error'] ? '<br><span class="text-danger">' . esc($row['last_error']) . '</span>' : '' ?>
                <?= $row['sent_at'] ? '<br>' . esc(format_datetime($row['sent_at'])) : '' ?></td>
            <td class="text-end"><?php if ($canRetry && $row['status'] === 'failed'): ?>
                <form method="post" action="/admin/notifications"><?= CSRF::field() ?><input type="hidden" name="notification_id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="return_status" value="<?= esc((string) $status) ?>">
                    <button class="btn btn-sm btn-outline-secondary" name="action" value="retry">Resend</button></form>
            <?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php View::end(); ?>

<?php

declare(strict_types=1);

Auth::requireStaff();

$canReview = Auth::can('review_download_requests');
if (is_post()) {
    if (!$canReview) {
        abort(403, 'You do not have permission to review download requests.');
    }
    try {
        DownloadRequestService::review((int) post_id('request_id'), post_string('decision'), $_POST['review_note'] ?? null, (int) Auth::id());
        flash('success', match (post_string('decision')) {
            'approve_download' => 'Approved. The client can download the file up to ' . DownloadRequestService::MAX_DOWNLOADS . ' times in the next ' . DownloadRequestService::VALID_DAYS . ' days.',
            'sent_off_platform' => 'Recorded as sent to the client outside the platform.',
            default => 'Request declined.',
        });
    } catch (ValidationException $exception) {
        flash('danger', $exception->getMessage());
    }
    redirect('/admin/download-requests' . (query_string('status') !== '' ? '?status=' . rawurlencode(query_string('status')) : ''));
}

$status = Validators::oneOf(query_string('status'), ['pending', 'approved', 'rejected']) ?? (query_string('status') === 'all' ? null : 'pending');
$requests = DownloadRequestService::adminList($status);

View::start('Download requests', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2">Download requests</h1>
<p class="text-body-secondary small">Clients ask here for copies of files from their history. Approving lets them download the file up to <?= DownloadRequestService::MAX_DOWNLOADS ?> times within <?= DownloadRequestService::VALID_DAYS ?> days. If you send it by email or WhatsApp instead, record that.</p>
<ul class="nav nav-tabs mb-3">
    <?php foreach (['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Declined', 'all' => 'All'] as $key => $text): ?>
        <?php $active = ($status ?? 'all') === $key; ?>
        <li class="nav-item"><a class="nav-link<?= $active ? ' active" aria-current="page' : '' ?>" href="/admin/download-requests?status=<?= $key ?>"><?= esc($text) ?></a></li>
    <?php endforeach; ?>
</ul>
<?php if ($requests === []): ?><p class="text-body-secondary">No requests here.</p><?php endif; ?>
<?php foreach ($requests as $request): ?>
    <div class="card mb-3"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <div>
                <p class="mb-1 fw-semibold"><a href="/admin/files/download?id=<?= (int) $request['file_id'] ?>"><?= esc((string) ($request['file_title'] ?? $request['original_name'])) ?></a>
                    <span class="badge text-bg-light border"><?= esc(ClientFileService::categoryLabel($request['category'])) ?></span>
                    <?= (int) $request['version_no'] > 1 ? '<span class="badge text-bg-info">v' . (int) $request['version_no'] . '</span>' : '' ?></p>
                <p class="small mb-1"><a href="/admin/clients/view?id=<?= (int) $request['company_id'] ?>"><?= esc($request['company_name']) ?></a> · asked by <?= esc($request['requested_by_name']) ?> · <?= esc(format_datetime($request['created_at'])) ?>
                    <?= $request['order_id'] !== null ? ' · <a href="/admin/orders/view?id=' . (int) $request['order_id'] . '">' . esc(Order::reference((int) $request['order_id'])) . '</a>' : ' · brand asset' ?></p>
                <?php if ($request['reason'] !== null): ?><p class="small mb-0">“<?= esc($request['reason']) ?>”</p><?php endif; ?>
            </div>
            <div class="text-md-end small">
                <?php if ($request['status'] === 'pending'): ?>
                    <span class="badge text-bg-warning">Waiting</span>
                <?php else: ?>
                    <span class="badge text-bg-<?= $request['status'] === 'approved' ? 'success' : 'secondary' ?>"><?= $request['status'] === 'approved' ? ($request['delivery_method'] === 'sent_off_platform' ? 'Sent off-platform' : 'Approved for download') : 'Declined' ?></span>
                    <p class="mb-0 mt-1"><?= esc((string) $request['reviewed_by_name']) ?> · <?= esc(format_datetime($request['reviewed_at'])) ?></p>
                    <?php if ($request['delivery_method'] === 'portal_download'): ?>
                        <p class="mb-0">Downloaded <?= (int) $request['download_count'] ?> of <?= (int) $request['max_downloads'] ?> · until <?= esc(format_datetime($request['download_expires_at'])) ?></p>
                    <?php endif; ?>
                    <?php if ($request['review_note'] !== null): ?><p class="mb-0">“<?= esc($request['review_note']) ?>”</p><?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($request['status'] === 'pending' && $canReview): ?>
            <form method="post" action="/admin/download-requests?status=<?= esc($status ?? 'all') ?>" class="row g-2 align-items-end mt-2">
                <?= CSRF::field() ?><input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                <div class="col-md-6">
                    <label class="form-label small" for="note-<?= (int) $request['id'] ?>">Note to the client (required when declining)</label>
                    <input class="form-control form-control-sm" id="note-<?= (int) $request['id'] ?>" name="review_note" maxlength="1000">
                </div>
                <div class="col-md-6 d-flex flex-wrap gap-2">
                    <?php if ($request['file_deleted_at'] === null): ?>
                        <button class="btn btn-sm btn-success" name="decision" value="approve_download">Approve download</button>
                        <button class="btn btn-sm btn-outline-success" name="decision" value="sent_off_platform">Sent another way</button>
                    <?php endif; ?>
                    <button class="btn btn-sm btn-outline-danger" name="decision" value="reject">Decline</button>
                </div>
            </form>
        <?php endif; ?>
    </div></div>
<?php endforeach; ?>
<?php View::end(); ?>

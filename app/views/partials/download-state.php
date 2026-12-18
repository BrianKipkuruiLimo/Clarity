<?php
/** @var array $file */
/** @var array|null $request the latest download request for this file */
/** @var string $returnTo */
$usable = $request !== null && $request['status'] === 'approved' && $request['delivery_method'] === 'portal_download'
    && $request['download_expires_at'] > gmdate('Y-m-d H:i:s') && (int) $request['download_count'] < (int) $request['max_downloads'];
?>
<?php if ($usable): ?>
    <a class="btn btn-sm btn-success" href="/account/download?request=<?= (int) $request['id'] ?>">Download</a>
    <span class="d-block text-body-secondary"><?= (int) $request['max_downloads'] - (int) $request['download_count'] ?> left · until <?= esc(format_date($request['download_expires_at'])) ?></span>
<?php elseif ($request !== null && $request['status'] === 'pending'): ?>
    <span class="badge text-bg-warning">Download requested</span>
<?php else: ?>
    <?php if ($request !== null && $request['status'] === 'approved' && $request['delivery_method'] === 'sent_off_platform'): ?>
        <span class="d-block text-body-secondary">Sent to you <?= esc(format_date($request['reviewed_at'])) ?></span>
    <?php elseif ($request !== null && $request['status'] === 'rejected'): ?>
        <span class="d-block text-body-secondary">Request declined<?= $request['review_note'] !== null ? ': ' . esc($request['review_note']) : '' ?></span>
    <?php elseif ($request !== null): ?>
        <span class="d-block text-body-secondary">Download period ended</span>
    <?php endif; ?>
    <form method="post" action="/account/request-download" class="d-inline">
        <?= CSRF::field() ?><input type="hidden" name="file_id" value="<?= (int) $file['id'] ?>">
        <input type="hidden" name="return_to" value="<?= esc($returnTo) ?>">
        <button class="btn btn-sm btn-outline-primary"><?= $request === null ? 'Request a copy' : 'Request again' ?></button>
    </form>
<?php endif; ?>

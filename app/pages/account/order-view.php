<?php

declare(strict_types=1);

Auth::requireClient();

$companyId = (int) Auth::companyId();
$order = ($id = query_id('id')) === null ? null : Order::find($id);
// Same answer for a missing order and another company's order.
if ($order === null || (int) $order['company_id'] !== $companyId) {
    abort(404, 'That order could not be found.');
}
$orderId = (int) $order['id'];
$items = Order::items($orderId);
$history = Order::statusHistory($orderId);
$notes = OrderLifecycle::notes($orderId, true);
$quotation = QuotationService::forOrder($orderId);
$revisions = $quotation === null ? [] : array_values(array_filter(QuotationService::revisions((int) $quotation['id']), static fn (array $revision): bool => $revision['sent_at'] !== null));
$decisions = $quotation === null ? [] : QuotationService::decisions((int) $quotation['id']);
$payments = Payment::forOrder($orderId);
$summary = Payment::summary($orderId);
$printSpecs = PrintSpecService::forOrder($orderId);
$fileGroups = ClientFileService::groupVersions(ClientFileService::orderFiles($orderId, true));
$requests = DownloadRequestService::latestByFile($companyId);
$returnTo = '/account/orders/view?id=' . $orderId;
$review = ReviewService::forOrder($orderId);
$reorderItem = null;
foreach ($items as $item) {
    if ($item['catalog_item_id'] !== null && Catalog::activeItem((int) $item['catalog_item_id']) !== null) {
        $reorderItem = (int) $item['catalog_item_id'];
        break;
    }
}
header('Cache-Control: no-store');

View::start(Order::reference($orderId), ['area' => 'account']);
View::partial('account-nav');
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="/account/orders">My orders</a></li>
    <li class="breadcrumb-item active" aria-current="page"><?= esc(Order::reference($orderId)) ?></li>
</ol></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h2 mb-1"><?= esc($order['title']) ?></h1>
        <p class="text-body-secondary mb-0"><?= esc(Order::reference($orderId)) ?> · <?= $order['order_type'] === 'direct' ? 'Order' : 'Quotation request' ?> · <?= esc(format_date($order['created_at'])) ?></p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <span class="badge text-bg-primary fs-6"><?= esc(Order::statusLabel($order['status'])) ?></span>
        <?php if ($reorderItem !== null): ?><a class="btn btn-sm btn-outline-primary" href="/pos/order?item=<?= $reorderItem ?>">Order this again</a><?php endif; ?>
    </div>
</div>
<?php if ($order['status'] === 'completed_delivered' && $review === null): ?>
    <div class="alert alert-success">This order is complete. <a href="/account/review?order=<?= $orderId ?>">Leave a review</a> to tell others about working with us.</div>
<?php elseif ($review !== null): ?>
    <p class="small">Your review: <span aria-hidden="true"><?= esc(ReviewService::stars((int) $review['rating'])) ?></span><span class="visually-hidden"><?= (int) $review['rating'] ?> out of 5</span>
        (<?= esc(['pending' => 'waiting for the studio to approve it', 'approved' => 'published', 'rejected' => 'not published'][$review['status']]) ?>)</p>
<?php endif; ?>
<?php if ($quotation !== null && $quotation['status'] === 'sent'): ?>
    <div class="alert alert-warning">A quotation is waiting for your decision. <a href="/account/quotation?order=<?= $orderId ?>">Review it</a></div>
<?php endif; ?>

<div class="row g-4">
<div class="col-lg-8">
    <section class="card mb-4" aria-labelledby="files-heading"><div class="card-body">
        <h2 class="h5" id="files-heading">Files: drafts, artwork and references</h2>
        <p class="small text-body-secondary">To get a copy of a file, request it and the studio will approve it.</p>
        <?php if ($fileGroups === []): ?><p class="text-body-secondary mb-0">No files yet.</p><?php endif; ?>
        <?php foreach ($fileGroups as $group): ?>
            <?php View::partial('client-file', ['group' => $group, 'requests' => $requests, 'returnTo' => $returnTo]); ?>
        <?php endforeach; ?>
    </div></section>

    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Your brief</h2>
        <?php foreach ($items as $item): ?>
            <p class="fw-semibold mb-1"><?= esc($item['item_name']) ?> × <?= (int) $item['quantity'] ?></p>
            <?php if ($item['specifications'] !== []): ?>
                <dl class="row small">
                    <?php foreach ($item['specifications'] as $answer): ?><dt class="col-sm-4"><?= esc((string) $answer['label']) ?></dt><dd class="col-sm-8"><?= esc((string) $answer['value']) ?></dd><?php endforeach; ?>
                </dl>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php foreach (preg_split('/\R{2,}/', trim((string) $order['brief'])) ?: [] as $paragraph): ?><p><?= nl2br(esc($paragraph)) ?></p><?php endforeach; ?>
        <?php if ($order['reference_slug'] !== null && Project::isPublic((int) $order['reference_project_id'])): ?>
            <p class="small mb-0">Referenced project: <a href="/project?slug=<?= esc(rawurlencode($order['reference_slug'])) ?>"><?= esc((string) $order['reference_title']) ?></a></p>
        <?php endif; ?>
    </div></section>

    <?php if ($printSpecs !== []): ?>
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Print specifications</h2>
        <p class="small text-body-secondary mb-1">Version <?= (int) $printSpecs[0]['version_no'] ?>, <?= esc(format_date($printSpecs[0]['created_at'])) ?></p>
        <?php View::partial('print-spec', ['spec' => $printSpecs[0]]); ?>
        <?php if (count($printSpecs) > 1): ?>
            <details class="small mt-2"><summary>Earlier versions (<?= count($printSpecs) - 1 ?>)</summary>
                <?php foreach (array_slice($printSpecs, 1) as $spec): ?>
                    <div class="border-top pt-2 mt-2"><p class="text-body-secondary mb-1">Version <?= (int) $spec['version_no'] ?>, <?= esc(format_date($spec['created_at'])) ?></p><?php View::partial('print-spec', ['spec' => $spec]); ?></div>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
    </div></section>
    <?php endif; ?>

    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Notes and agreements</h2>
        <p class="small text-body-secondary">What the studio recorded from your conversations.</p>
        <?php if ($notes === []): ?><p class="text-body-secondary mb-0">No notes yet.</p><?php endif; ?>
        <?php foreach ($notes as $note): ?>
            <div class="border-top pt-2 mt-2">
                <p class="small text-body-secondary mb-1"><?= esc(label($note['note_type'])) ?> · <?= esc(format_datetime($note['created_at'])) ?> · <?= esc($note['created_by_name']) ?></p>
                <p class="mb-0"><?= nl2br(esc($note['body'])) ?></p>
            </div>
        <?php endforeach; ?>
    </div></section>
</div>

<div class="col-lg-4">
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Price and payments</h2>
        <?php if ($quotation !== null && $quotation['initial_amount'] !== null): ?>
            <p class="small mb-1">First quoted: <?= esc(money($quotation['initial_amount'], $quotation['currency'])) ?></p>
        <?php endif; ?>
        <?php if ($order['agreed_amount'] !== null): ?>
            <p class="mb-2">Agreed price: <strong><?= esc(money($order['agreed_amount'], $order['currency'])) ?></strong></p>
            <dl class="row small mb-2">
                <dt class="col-6">Paid</dt><dd class="col-6 text-end"><?= esc(money($summary['paid'], $order['currency'])) ?></dd>
                <dt class="col-6">Balance due</dt><dd class="col-6 text-end fw-semibold"><?= esc(money($summary['balance'], $order['currency'])) ?></dd>
                <?php if ($summary['credit'] !== null): ?><dt class="col-6">Credit</dt><dd class="col-6 text-end"><?= esc(money($summary['credit'], $order['currency'])) ?></dd><?php endif; ?>
            </dl>
        <?php else: ?>
            <p class="text-body-secondary small">The price has not been agreed yet.</p>
        <?php endif; ?>
        <?php foreach ($payments as $payment): ?>
            <p class="small mb-1<?= $payment['status'] === 'voided' ? ' text-body-secondary text-decoration-line-through' : '' ?>">
                <a href="/account/receipt?id=<?= (int) $payment['id'] ?>"><?= esc(Payment::receiptNumber($payment)) ?></a> · <?= esc(format_date($payment['paid_on'])) ?> · <?= esc(money($payment['amount'], $payment['currency'])) ?></p>
        <?php endforeach; ?>
    </div></section>

    <?php if ($revisions !== []): ?>
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Quotation history</h2>
        <ul class="small ps-3 mb-2">
            <?php foreach ($revisions as $revision): ?>
                <li>Version <?= (int) $revision['revision_no'] ?>: <?= esc(money($revision['amount'], $quotation['currency'])) ?> · sent <?= esc(format_date($revision['sent_at'])) ?></li>
            <?php endforeach; ?>
        </ul>
        <?php foreach ($decisions as $decision): ?>
            <p class="small mb-1"><?= $decision['decision'] === 'accepted' ? 'Accepted' : 'Declined' ?> version <?= (int) $decision['revision_no'] ?> on <?= esc(format_date($decision['created_at'])) ?></p>
        <?php endforeach; ?>
        <a class="small" href="/account/quotation?order=<?= $orderId ?>">View the latest quotation</a>
    </div></section>
    <?php endif; ?>

    <section class="card"><div class="card-body">
        <h2 class="h5">Progress</h2>
        <ol class="list-unstyled small mb-0">
            <?php foreach ($history as $entry): ?>
                <li class="mb-2"><strong><?= esc(Order::statusLabel($entry['to_status'])) ?></strong><br><?= esc(format_datetime($entry['changed_at'])) ?></li>
            <?php endforeach; ?>
        </ol>
    </div></section>
</div>
</div>
<?php View::end(); ?>

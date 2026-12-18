<?php

declare(strict_types=1);

Auth::requireClient();

$company = Company::find((int) Auth::companyId());
// Expire any lapsed quotations first so the list below is accurate.
$openOrders = Database::fetchAll(
    "SELECT o.id FROM orders o JOIN quotations q ON q.order_id = o.id WHERE o.company_id = :company_id AND q.status = 'sent'",
    ['company_id' => (int) Auth::companyId()]
);
foreach ($openOrders as $open) {
    QuotationService::expireDue((int) $open['id']);
}
$awaiting = Database::fetchAll(
    "SELECT o.id, o.title, q.valid_until,
            (SELECT r.amount FROM quotation_revisions r WHERE r.quotation_id = q.id AND r.sent_at IS NOT NULL ORDER BY r.revision_no DESC LIMIT 1) AS amount
     FROM orders o JOIN quotations q ON q.order_id = o.id
     WHERE o.company_id = :company_id AND q.status = 'sent' ORDER BY q.valid_until",
    ['company_id' => (int) Auth::companyId()]
);

$reviewable = ReviewService::reviewableOrders((int) Auth::companyId());

View::start('My account', ['area' => 'account']);
View::partial('account-nav');
?>
<h1 class="h2">Welcome, <?= esc(Auth::user()['name']) ?></h1>
<p class="lead"><?= esc((string) ($company['name'] ?? '')) ?></p>
<?php if ($awaiting !== []): ?>
    <section class="alert alert-info mt-3" aria-labelledby="awaiting-heading">
        <h2 class="h5" id="awaiting-heading">Quotations waiting for your decision</h2>
        <ul class="mb-0">
            <?php foreach ($awaiting as $row): ?>
                <li><a href="/account/quotation?order=<?= (int) $row['id'] ?>"><?= esc($row['title']) ?></a>:
                    <?= esc(money($row['amount'])) ?>, valid until <?= esc(format_date($row['valid_until'])) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<?php if ($reviewable !== []): ?>
    <section class="alert alert-light border mt-3" aria-labelledby="review-heading">
        <h2 class="h6" id="review-heading">Completed work you can review</h2>
        <ul class="mb-0 small">
            <?php foreach ($reviewable as $row): ?><li><a href="/account/review?order=<?= (int) $row['id'] ?>"><?= esc($row['title']) ?></a></li><?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<div class="row g-3 mt-2">
    <div class="col-md-6 col-lg-4">
        <div class="card h-100"><div class="card-body d-flex flex-column">
            <h2 class="h5">My orders</h2>
            <p class="flex-grow-1">Every order and quotation, with drafts, artwork, print specifications, notes and progress.</p>
            <a class="btn btn-primary align-self-start" href="/account/orders">View my orders</a>
        </div></div>
    </div>
    <div class="col-md-6 col-lg-4">
        <div class="card h-100"><div class="card-body d-flex flex-column">
            <h2 class="h5">Brand assets</h2>
            <p class="flex-grow-1">Your logos and brand files kept by the studio. Request a copy whenever you need one.</p>
            <a class="btn btn-outline-primary align-self-start" href="/account/brand-assets">View brand assets</a>
        </div></div>
    </div>
    <div class="col-md-6 col-lg-4">
        <div class="card h-100"><div class="card-body d-flex flex-column">
            <h2 class="h5">Payments</h2>
            <p class="flex-grow-1">Balances due, payments the studio has recorded, and printable receipts.</p>
            <a class="btn btn-outline-primary align-self-start" href="/account/payments">View payments</a>
        </div></div>
    </div>
    <div class="col-md-6 col-lg-4">
        <div class="card h-100"><div class="card-body d-flex flex-column">
            <h2 class="h5">My projects</h2>
            <p class="flex-grow-1">Completed work recorded for your company, and whether it may appear in the studio's gallery.</p>
            <a class="btn btn-outline-primary align-self-start" href="/account/projects">View my projects</a>
        </div></div>
    </div>
    <div class="col-md-6 col-lg-4">
        <div class="card h-100"><div class="card-body d-flex flex-column">
            <h2 class="h5">Start something new</h2>
            <p class="flex-grow-1">Browse our services or describe what you need.</p>
            <a class="btn btn-outline-secondary align-self-start" href="/pos/catalog">Browse services</a>
        </div></div>
    </div>
</div>
<?php View::end(); ?>

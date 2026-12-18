<?php

declare(strict_types=1);

Auth::requireClient();

$companyId = (int) Auth::companyId();
$orderId = is_post() ? post_id('order') : query_id('order');
$order = $orderId === null ? null : Order::find($orderId);
// Same answer for "does not exist" and "belongs to another company".
if ($order === null || (int) $order['company_id'] !== $companyId) {
    abort(404, 'That order could not be found.');
}
$orderId = (int) $order['id'];
$errors = [];

if (is_post()) {
    $decision = post_string('decision');
    try {
        if ($decision === 'accepted' && ($_POST['confirm'] ?? '') !== '1') {
            throw ValidationException::single('confirm', 'Tick the box to confirm you accept this quotation.');
        }
        QuotationService::decide($orderId, (int) post_id('revision_id'), $decision,
            ['method' => 'client_portal', 'note' => $_POST['note'] ?? null], (int) Auth::id());
        flash('success', $decision === 'accepted'
            ? 'Thank you. Your acceptance is recorded and the studio will be in touch about the next step.'
            : 'Your response is recorded. The studio will contact you to discuss it.');
        redirect('/account/quotation?order=' . $orderId);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
    }
}

$quotation = QuotationService::forOrder($orderId);
$revision = $quotation === null ? null : QuotationService::latestSent((int) $quotation['id']);
if ($revision === null) {
    abort(404, 'There is no quotation for this order yet.');
}
$decisions = QuotationService::decisions((int) $quotation['id']);
$currency = $quotation['currency'];
header('Cache-Control: no-store');

View::start('Quotation for ' . Order::reference($orderId), ['area' => 'account']);
View::partial('account-nav');
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="/account/dashboard">My account</a></li>
    <li class="breadcrumb-item active" aria-current="page">Quotation <?= esc(Order::reference($orderId)) ?></li>
</ol></nav>
<h1 class="h2">Quotation: <?= esc($order['title']) ?></h1>
<p class="text-body-secondary"><?= esc(Order::reference($orderId)) ?> · version <?= (int) $revision['revision_no'] ?> · sent <?= esc(format_datetime($revision['sent_at'])) ?></p>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>

<div class="row g-4">
<div class="col-lg-8">
    <div class="card"><div class="card-body">
        <?php if ($revision['line_items'] !== []): ?>
            <table class="table">
                <thead><tr><th scope="col">Item</th><th scope="col" class="text-end">Qty</th><th scope="col" class="text-end">Unit price</th><th scope="col" class="text-end">Total</th></tr></thead>
                <tbody>
                <?php foreach ($revision['line_items'] as $line): ?>
                    <tr><td><?= esc((string) $line['description']) ?></td><td class="text-end"><?= (int) $line['quantity'] ?></td>
                        <td class="text-end"><?= esc(money((string) $line['unit_price'], $currency)) ?></td><td class="text-end"><?= esc(money((string) $line['total'], $currency)) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <p class="fs-4 mb-1">Total: <strong><?= esc(money($revision['amount'], $currency)) ?></strong></p>
        <p class="text-body-secondary">Valid until <?= esc(format_date($revision['valid_until'])) ?></p>
        <?php if ($revision['scope_notes'] !== null): ?>
            <h2 class="h6">What is included</h2>
            <p class="mb-0"><?= nl2br(esc($revision['scope_notes'])) ?></p>
        <?php endif; ?>
    </div></div>
</div>
<div class="col-lg-4">
    <div class="card"><div class="card-body">
    <?php if ($quotation['status'] === 'sent'): ?>
        <h2 class="h5">Your decision</h2>
        <form method="post" action="/account/quotation" novalidate>
            <?= CSRF::field() ?><input type="hidden" name="order" value="<?= $orderId ?>">
            <input type="hidden" name="revision_id" value="<?= (int) $revision['id'] ?>">
            <div class="form-check mb-3">
                <input class="form-check-input<?= invalid_class($errors, 'confirm') ?>" type="checkbox" id="confirm" name="confirm" value="1">
                <label class="form-check-label" for="confirm">I accept this quotation of <?= esc(money($revision['amount'], $currency)) ?> on behalf of <?= esc($order['company_name']) ?>.</label>
                <?= field_error($errors, 'confirm') ?>
            </div>
            <label class="form-label small" for="note">Comment (optional)</label>
            <textarea class="form-control mb-3" id="note" name="note" rows="2" maxlength="2000"></textarea>
            <div class="d-grid gap-2">
                <button class="btn btn-success" name="decision" value="accepted">Accept quotation</button>
                <button class="btn btn-outline-danger" name="decision" value="rejected" data-confirm="Decline this quotation? The studio will contact you to discuss it.">Decline</button>
            </div>
        </form>
        <p class="small text-body-secondary mt-3 mb-0">Questions about the price or scope? Contact the studio by phone or WhatsApp before deciding.</p>
    <?php elseif ($quotation['status'] === 'accepted'): ?>
        <h2 class="h5">Accepted</h2>
        <p class="mb-0">You accepted <?= esc(money($quotation['final_agreed_amount'], $currency)) ?> on <?= esc(format_datetime($quotation['decided_at'])) ?>.</p>
    <?php elseif ($quotation['status'] === 'expired'): ?>
        <h2 class="h5">Expired</h2>
        <p class="mb-0">This quotation is past its validity date. Contact the studio for an updated one.</p>
    <?php else: ?>
        <h2 class="h5">Declined</h2>
        <p class="mb-0">You declined this quotation. The studio may send a revised version.</p>
    <?php endif; ?>
    </div></div>
</div>
</div>
<?php View::end(); ?>

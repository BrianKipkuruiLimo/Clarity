<?php

declare(strict_types=1);

Auth::requireClient();
$companyId = (int) Auth::companyId();
$orderId = is_post() ? post_id('order_id') : query_id('order');
$order = $orderId === null ? null : Order::find($orderId);
if ($order === null || (int) $order['company_id'] !== $companyId) {
    abort(404, 'That order could not be found.');
}
$orderId = (int) $order['id'];
$existing = ReviewService::forOrder($orderId);
$errors = [];

if (is_post()) {
    try {
        ReviewService::submit($orderId, $companyId, (int) Auth::id(), $_POST);
        flash('success', 'Thank you for your review. It will appear on the site once the studio has approved it.');
        redirect('/account/orders/view?id=' . $orderId);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
    }
}
$values = is_post() ? $_POST : ['rating' => '5', 'show_as' => 'company'];

View::start('Review ' . $order['title'], ['area' => 'account']);
View::partial('account-nav');
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small"><li class="breadcrumb-item"><a href="/account/orders">Orders</a></li><li class="breadcrumb-item"><a href="/account/orders/view?id=<?= $orderId ?>"><?= esc(Order::reference($orderId)) ?></a></li><li class="breadcrumb-item active" aria-current="page">Review</li></ol></nav>
<h1 class="h2">Review: <?= esc($order['title']) ?></h1>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>
<?php if ($existing !== null): ?>
    <p>You reviewed this order on <?= esc(format_date($existing['created_at'])) ?>: <?= esc(ReviewService::stars((int) $existing['rating'])) ?></p>
<?php elseif ($order['status'] !== 'completed_delivered'): ?>
    <p>You can leave a review once the order is completed.</p>
<?php else: ?>
<form method="post" action="/account/review" class="card" style="max-width:40rem" novalidate><div class="card-body">
    <?= CSRF::field() ?><input type="hidden" name="order_id" value="<?= $orderId ?>">
    <fieldset class="mb-3">
        <legend class="form-label">Rating</legend>
        <?php for ($star = 5; $star >= 1; $star--): ?>
            <div class="form-check form-check-inline">
                <input class="form-check-input<?= invalid_class($errors, 'rating') ?>" type="radio" name="rating" id="rating<?= $star ?>" value="<?= $star ?>"<?= (string) ($values['rating'] ?? '') === (string) $star ? ' checked' : '' ?>>
                <label class="form-check-label" for="rating<?= $star ?>"><span aria-hidden="true"><?= esc(ReviewService::stars($star)) ?></span><span class="visually-hidden"><?= $star ?> star<?= $star > 1 ? 's' : '' ?></span></label>
            </div>
        <?php endfor; ?>
        <?= field_error($errors, 'rating') ?>
    </fieldset>
    <div class="mb-3">
        <label class="form-label" for="comment">Comment (optional)</label>
        <textarea class="form-control<?= invalid_class($errors, 'comment') ?>" id="comment" name="comment" rows="5" maxlength="2000"><?= old($values, 'comment') ?></textarea>
        <?= field_error($errors, 'comment') ?>
    </div>
    <fieldset class="mb-3">
        <legend class="form-label">Show my review</legend>
        <div class="form-check"><input class="form-check-input" type="radio" name="show_as" id="show_company" value="company"<?= ($values['show_as'] ?? '') === 'company' ? ' checked' : '' ?>><label class="form-check-label" for="show_company">With our company name (<?= esc((string) (Company::find($companyId)['name'] ?? '')) ?>)</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="show_as" id="show_anon" value="anonymous"<?= ($values['show_as'] ?? '') === 'anonymous' ? ' checked' : '' ?>><label class="form-check-label" for="show_anon">Anonymously</label></div>
        <?= field_error($errors, 'show_as') ?>
    </fieldset>
    <p class="small text-body-secondary">Reviews are checked by the studio before they appear on the site. You can't edit a review after sending it.</p>
    <button class="btn btn-primary">Send review</button>
</div></form>
<?php endif; ?>
<?php View::end(); ?>

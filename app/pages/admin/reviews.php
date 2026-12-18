<?php

declare(strict_types=1);

Auth::requireStaff();
$canModerate = Auth::can('moderate_reviews');
$errors = [];
$failedId = null;

if (is_post()) {
    if (!$canModerate) {
        abort(403, 'You do not have permission to moderate reviews.');
    }
    try {
        ReviewService::moderate((int) post_id('review_id'), post_string('decision'), $_POST['moderation_note'] ?? null, (int) Auth::id());
        flash('success', post_string('decision') === 'approve' ? 'Review approved and now public.' : 'Review rejected. It is not shown publicly.');
        redirect('/admin/reviews' . (query_string('status') !== '' ? '?status=' . rawurlencode(query_string('status')) : ''));
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
        $failedId = post_id('review_id');
    }
}

$status = in_array(query_string('status'), ['pending', 'approved', 'rejected'], true) ? query_string('status') : null;
$reviews = ReviewService::adminList($status);
$badge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'secondary'];

View::start('Reviews', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2">Reviews</h1>
<p class="text-body-secondary small">Clients can review completed orders. Only approved reviews appear on the public <a href="/pos/reviews">Reviews</a> page.</p>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>
<ul class="nav nav-tabs mb-3">
    <?php foreach ([null => 'All', 'pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $text): ?>
        <li class="nav-item"><a class="nav-link<?= $status === ($key ?: null) ? ' active' : '' ?>" href="/admin/reviews<?= $key ? '?status=' . $key : '' ?>"><?= esc($text) ?></a></li>
    <?php endforeach; ?>
</ul>
<?php if ($reviews === []): ?><p class="text-body-secondary">No reviews.</p><?php endif; ?>
<?php foreach ($reviews as $review): ?>
    <article class="card mb-3"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <div>
                <span class="text-warning" aria-hidden="true"><?= esc(ReviewService::stars((int) $review['rating'])) ?></span>
                <span class="visually-hidden"><?= (int) $review['rating'] ?> out of 5</span>
                <strong class="ms-2"><?= esc($review['company_name']) ?></strong>
                <?= $review['show_as'] === 'anonymous' ? '<span class="badge text-bg-light">Shown anonymously</span>' : '' ?>
                <span class="small text-body-secondary"> · <a href="/admin/orders/view?id=<?= (int) $review['order_id'] ?>"><?= esc(Order::reference((int) $review['order_id'])) ?></a> <?= esc($review['order_title']) ?> · <?= esc(format_date($review['created_at'])) ?></span>
            </div>
            <span class="badge text-bg-<?= $badge[$review['status']] ?> align-self-start"><?= esc(label($review['status'])) ?></span>
        </div>
        <p class="mt-2 mb-2"><?= $review['comment'] === null ? '<em class="text-body-secondary">No comment</em>' : nl2br(esc($review['comment'])) ?></p>
        <?php if ($review['moderated_at'] !== null): ?>
            <p class="small text-body-secondary mb-2"><?= esc(label($review['status'])) ?> by <?= esc((string) $review['moderated_by_name']) ?>, <?= esc(format_datetime($review['moderated_at'])) ?><?= $review['moderation_note'] ? ': ' . esc($review['moderation_note']) : '' ?></p>
        <?php endif; ?>
        <?php if ($canModerate): ?>
            <form method="post" action="/admin/reviews<?= $status ? '?status=' . $status : '' ?>" class="d-flex flex-wrap gap-2 align-items-start" novalidate>
                <?= CSRF::field() ?><input type="hidden" name="review_id" value="<?= (int) $review['id'] ?>">
                <div class="flex-grow-1" style="min-width:14rem">
                    <label class="visually-hidden" for="note-<?= (int) $review['id'] ?>">Note</label>
                    <input class="form-control form-control-sm<?= $failedId === (int) $review['id'] ? invalid_class($errors, 'moderation_note') : '' ?>" id="note-<?= (int) $review['id'] ?>" name="moderation_note" maxlength="500" placeholder="Note (required to reject; studio only)">
                    <?= $failedId === (int) $review['id'] ? field_error($errors, 'moderation_note') : '' ?>
                </div>
                <?php if ($review['status'] !== 'approved'): ?><button class="btn btn-sm btn-success" name="decision" value="approve">Approve</button><?php endif; ?>
                <?php if ($review['status'] !== 'rejected'): ?><button class="btn btn-sm btn-outline-danger" name="decision" value="reject"><?= $review['status'] === 'approved' ? 'Hide (reject)' : 'Reject' ?></button><?php endif; ?>
            </form>
        <?php endif; ?>
    </div></article>
<?php endforeach; ?>
<?php View::end(); ?>

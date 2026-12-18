<?php

declare(strict_types=1);

$list = ReviewService::publicList(max(1, (int) (query_id('page') ?? 1)));
$stats = ReviewService::stats();

View::start('Client reviews', ['area' => 'public']);
?>
<h1 class="h2">What our clients say</h1>
<?php if ($stats['count'] > 0): ?>
    <p class="lead"><span aria-hidden="true"><?= esc(ReviewService::stars((int) round((float) $stats['average']))) ?></span>
        <?= esc(number_format((float) $stats['average'], 1)) ?> out of 5 from <?= $stats['count'] ?> review<?= $stats['count'] === 1 ? '' : 's' ?></p>
<?php endif; ?>
<p class="text-body-secondary small">Reviews come from clients with a completed order and are checked by the studio before they appear.</p>
<?php if ($list['items'] === []): ?>
    <p>No reviews yet.</p>
<?php endif; ?>
<div class="row row-cols-1 row-cols-md-2 g-3">
    <?php foreach ($list['items'] as $review): ?>
        <div class="col"><figure class="card h-100 mb-0"><div class="card-body">
            <p class="mb-2"><span aria-hidden="true" class="text-warning"><?= esc(ReviewService::stars((int) $review['rating'])) ?></span><span class="visually-hidden"><?= (int) $review['rating'] ?> out of 5</span></p>
            <?php if ($review['comment'] !== null): ?><blockquote class="blockquote fs-6 mb-2"><p class="mb-0"><?= nl2br(esc($review['comment'])) ?></p></blockquote><?php endif; ?>
            <figcaption class="small text-body-secondary"><?= esc($review['display_name'] ?? 'A client') ?> · <?= esc(format_date($review['created_at'])) ?></figcaption>
        </div></figure></div>
    <?php endforeach; ?>
</div>
<?php if ($list['pages'] > 1): ?>
    <nav class="mt-4" aria-label="Review pages"><ul class="pagination">
        <?php for ($page = 1; $page <= $list['pages']; $page++): ?>
            <li class="page-item<?= $page === $list['page'] ? ' active' : '' ?>"><a class="page-link" href="/pos/reviews?page=<?= $page ?>"<?= $page === $list['page'] ? ' aria-current="page"' : '' ?>><?= $page ?></a></li>
        <?php endfor; ?>
    </ul></nav>
<?php endif; ?>
<?php View::end(); ?>

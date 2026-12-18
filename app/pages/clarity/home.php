<?php

declare(strict_types=1);

$recent = Project::publicList(null, 6)['items'];
$categories = GalleryCategory::withPublishedProjects();
$reviews = ReviewService::publicList(1, 3)['items'];

View::start('Branding, design and print', ['area' => 'public']);
?>
<section class="py-4 py-lg-5 mb-4 border-bottom">
    <div class="row align-items-center g-4">
        <div class="col-lg-7">
            <h1 class="display-5 fw-semibold">Branding, design, artwork and print, done properly.</h1>
            <p class="lead text-body-secondary">See work we have completed for our clients, then tell us what you need. Every client gets an account that keeps their briefs, approvals, artwork and print specifications together for the next job.</p>
            <div class="d-flex flex-wrap gap-2 mt-4">
                <a class="btn btn-primary btn-lg" href="/gallery">See our work</a>
                <a class="btn btn-outline-secondary btn-lg" href="/pos/catalog">Services and prices</a>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card bg-body-tertiary border-0"><div class="card-body p-4">
                <h2 class="h5">How it works</h2>
                <ol class="mb-0 ps-3">
                    <li class="mb-2">Choose a service, or send a brief and ask for a quotation.</li>
                    <li class="mb-2">We agree the price and details with you by phone, WhatsApp or email.</li>
                    <li class="mb-2">Review drafts, approve the final design, and we produce it.</li>
                    <li>Everything stays in your account for reprints and repeat work.</li>
                </ol>
            </div></div>
        </div>
    </div>
</section>

<section aria-labelledby="recent-heading">
    <div class="d-flex justify-content-between align-items-baseline mb-3">
        <h2 class="h3" id="recent-heading">Recent work</h2>
        <?php if ($recent !== []): ?><a href="/gallery">View the full gallery</a><?php endif; ?>
    </div>
    <?php if ($recent === []): ?>
        <p class="text-body-secondary">Our gallery is being prepared. In the meantime, <a href="/pos/catalog">browse our services</a>.</p>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-4">
            <?php foreach ($recent as $project): ?>
                <div class="col"><?php View::partial('project-card', ['project' => $project]); ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($reviews !== []): ?>
<section class="mt-5" aria-labelledby="reviews-heading">
    <div class="d-flex justify-content-between align-items-baseline">
        <h2 class="h3" id="reviews-heading">What clients say</h2>
        <a href="/pos/reviews">All reviews</a>
    </div>
    <div class="row row-cols-1 row-cols-md-3 g-3 mt-1">
        <?php foreach ($reviews as $review): ?>
            <div class="col"><figure class="card h-100 mb-0"><div class="card-body">
                <p class="mb-2 text-warning"><span aria-hidden="true"><?= esc(ReviewService::stars((int) $review['rating'])) ?></span><span class="visually-hidden"><?= (int) $review['rating'] ?> out of 5</span></p>
                <?php if ($review['comment'] !== null): ?><blockquote class="fs-6 mb-2"><?= esc(text_truncate($review['comment'], 280)) ?></blockquote><?php endif; ?>
                <figcaption class="small text-body-secondary"><?= esc($review['display_name'] ?? 'A client') ?></figcaption>
            </div></figure></div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($categories !== []): ?>
<section class="mt-5" aria-labelledby="categories-heading">
    <h2 class="h3" id="categories-heading">Browse by type of work</h2>
    <div class="d-flex flex-wrap gap-2 mt-3">
        <?php foreach ($categories as $category): ?>
            <a class="btn btn-outline-dark" href="/gallery?category=<?= esc(rawurlencode($category['slug'])) ?>">
                <?= esc($category['name']) ?> <span class="badge text-bg-light"><?= (int) $category['project_count'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<?php View::end(); ?>

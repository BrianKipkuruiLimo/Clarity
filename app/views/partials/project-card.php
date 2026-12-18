<?php
/** @var array $project row from Project::publicList() or related() */
?>
<article class="card h-100 project-card">
    <?php if ($project['cover_file_id'] !== null): ?>
        <img class="card-img-top project-cover" src="/media/gallery?id=<?= (int) $project['cover_file_id'] ?>"
             alt="<?= esc((string) $project['cover_alt']) ?>" loading="lazy">
    <?php else: ?>
        <div class="card-img-top project-cover project-cover-empty" aria-hidden="true"></div>
    <?php endif; ?>
    <div class="card-body">
        <?php if ($project['category_name'] !== null): ?>
            <p class="small text-uppercase text-body-secondary mb-1"><?= esc($project['category_name']) ?></p>
        <?php endif; ?>
        <h3 class="h5 card-title">
            <a class="stretched-link text-reset text-decoration-none" href="/project?slug=<?= esc(rawurlencode($project['slug'])) ?>"><?= esc($project['title']) ?></a>
        </h3>
        <?php if ($project['display_company'] !== null): ?>
            <p class="small mb-2">For <?= esc($project['display_company']) ?></p>
        <?php endif; ?>
        <p class="card-text text-body-secondary"><?= esc(text_truncate((string) $project['summary'], 140)) ?></p>
    </div>
</article>

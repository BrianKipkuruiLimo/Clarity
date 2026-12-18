<?php

declare(strict_types=1);

$slug = query_string('slug');
if ($slug === '' || preg_match('/^[a-z0-9-]{1,190}$/', $slug) !== 1) {
    abort(404, 'That project could not be found.');
}
$project = Project::publicBySlug($slug);
$isPreview = false;
if ($project === null && Auth::isStaff()) {
    // Staff can preview a private project exactly as it would appear once published.
    $project = Project::previewBySlug($slug);
    $isPreview = $project !== null;
}
if ($project === null) {
    abort(404, 'That project could not be found. It may have been removed from the gallery.');
}
if ($isPreview) {
    header('Cache-Control: no-store');
}
$projectId = (int) $project['id'];
$images = Project::images($projectId);
$specifications = Project::specifications($projectId);
$related = $isPreview ? [] : Project::related($projectId, $project['gallery_category_id'] === null ? null : (int) $project['gallery_category_id']);

View::start($project['title'], ['area' => 'public']);
?>
<?php if ($isPreview): ?>
    <div class="alert alert-warning" role="status">
        <strong>Preview.</strong> This project is not in the public gallery; only studio staff can see this page.
        <a href="/admin/projects/view?id=<?= $projectId ?>">Back to the project</a>
    </div>
<?php endif; ?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="/gallery">Gallery</a></li>
        <?php if ($project['category_slug'] !== null): ?>
            <li class="breadcrumb-item"><a href="/gallery?category=<?= esc(rawurlencode($project['category_slug'])) ?>"><?= esc($project['category_name']) ?></a></li>
        <?php endif; ?>
        <li class="breadcrumb-item active" aria-current="page"><?= esc($project['title']) ?></li>
    </ol>
</nav>

<div class="row g-4 g-lg-5">
    <div class="col-lg-8">
        <h1 class="h2"><?= esc($project['title']) ?></h1>
        <?php if ($project['display_company'] !== null): ?><p class="lead mb-2">For <?= esc($project['display_company']) ?></p><?php endif; ?>
        <?php if ($project['summary'] !== null): ?><p class="fs-5 text-body-secondary"><?= esc($project['summary']) ?></p><?php endif; ?>

        <?php foreach ($images as $image): ?>
            <figure class="figure w-100 mb-4">
                <img class="figure-img img-fluid rounded border w-100" src="/media/gallery?id=<?= (int) $image['file_id'] ?>" alt="<?= esc($image['alt_text']) ?>" loading="lazy">
                <?php if ($image['caption'] !== null): ?><figcaption class="figure-caption"><?= esc($image['caption']) ?></figcaption><?php endif; ?>
            </figure>
        <?php endforeach; ?>

        <?php if ($project['case_study'] !== null): ?>
            <h2 class="h4 mt-4">About the project</h2>
            <?php // Plain text by design (no HTML stored); paragraphs come from blank lines. ?>
            <?php foreach (preg_split('/\R{2,}/', trim((string) $project['case_study'])) ?: [] as $paragraph): ?>
                <p><?= nl2br(esc($paragraph)) ?></p>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <aside class="col-lg-4">
        <div class="card position-sticky top-0"><div class="card-body">
            <h2 class="h5">Project details</h2>
            <dl class="row mb-3 small">
                <?php if ($project['category_name'] !== null): ?>
                    <dt class="col-5">Type</dt><dd class="col-7"><?= esc($project['category_name']) ?></dd>
                <?php endif; ?>
                <?php if ($project['completed_on'] !== null): ?>
                    <dt class="col-5">Completed</dt><dd class="col-7"><?= esc(format_date($project['completed_on'])) ?></dd>
                <?php endif; ?>
                <?php foreach ($specifications as $specification): ?>
                    <dt class="col-5"><?= esc($specification['label']) ?></dt><dd class="col-7"><?= esc($specification['value']) ?></dd>
                <?php endforeach; ?>
            </dl>
            <p class="small">Want something like this? Reference this project in your request and we will use it as a starting point.</p>
            <a class="btn btn-primary w-100" href="/pos/order?reference=<?= $projectId ?>">Reference this project</a>
        </div></div>
    </aside>
</div>

<?php if ($related !== []): ?>
<section class="mt-5" aria-labelledby="related-heading">
    <h2 class="h4" id="related-heading">More <?= esc(strtolower((string) $project['category_name'])) ?> work</h2>
    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-4">
        <?php foreach ($related as $item): ?>
            <div class="col"><?php View::partial('project-card', ['project' => $item]); ?></div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<?php View::end(); ?>

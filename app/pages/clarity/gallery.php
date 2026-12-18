<?php

declare(strict_types=1);

const GALLERY_PAGE_SIZE = 12;

$categories = GalleryCategory::withPublishedProjects();
$categorySlug = query_string('category');
$category = $categorySlug === '' ? null : GalleryCategory::findBySlug($categorySlug);
if ($categorySlug !== '' && $category === null) {
    abort(404, 'That gallery category does not exist.');
}
$page = max(1, (int) (Validators::positiveInt($_GET['page'] ?? '1') ?? 1));
$result = Project::publicList($category === null ? null : (int) $category['id'], GALLERY_PAGE_SIZE, ($page - 1) * GALLERY_PAGE_SIZE);
$pageCount = max(1, (int) ceil($result['total'] / GALLERY_PAGE_SIZE));
if ($page > $pageCount) {
    abort(404, 'That gallery page does not exist.');
}
$pageLink = static function (int $number) use ($category): string {
    $query = array_filter(['category' => $category['slug'] ?? null, 'page' => $number > 1 ? $number : null]);
    return '/gallery' . ($query === [] ? '' : '?' . http_build_query($query));
};

View::start($category === null ? 'Gallery' : $category['name'] . ' gallery', ['area' => 'public']);
?>
<h1 class="h2"><?= $category === null ? 'Our work' : esc($category['name']) ?></h1>
<p class="text-body-secondary">Projects shown here are published with our clients' permission.</p>

<?php if ($categories !== []): ?>
<nav aria-label="Gallery categories" class="mb-4">
    <ul class="nav nav-pills flex-wrap gap-1">
        <li class="nav-item"><a class="nav-link<?= $category === null ? ' active" aria-current="page' : '' ?>" href="/gallery">All</a></li>
        <?php foreach ($categories as $item): ?>
            <?php $active = $category !== null && (int) $category['id'] === (int) $item['id']; ?>
            <li class="nav-item"><a class="nav-link<?= $active ? ' active" aria-current="page' : '' ?>" href="/gallery?category=<?= esc(rawurlencode($item['slug'])) ?>"><?= esc($item['name']) ?></a></li>
        <?php endforeach; ?>
    </ul>
</nav>
<?php endif; ?>

<?php if ($result['items'] === []): ?>
    <p>No projects to show here yet. <a href="/pos/catalog">Browse our services</a> instead.</p>
<?php else: ?>
    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-4">
        <?php foreach ($result['items'] as $project): ?>
            <div class="col"><?php View::partial('project-card', ['project' => $project]); ?></div>
        <?php endforeach; ?>
    </div>
    <?php if ($pageCount > 1): ?>
    <nav class="mt-4" aria-label="Gallery pages">
        <ul class="pagination justify-content-center">
            <?php for ($number = 1; $number <= $pageCount; $number++): ?>
                <li class="page-item<?= $number === $page ? ' active' : '' ?>">
                    <a class="page-link" href="<?= esc($pageLink($number)) ?>"<?= $number === $page ? ' aria-current="page"' : '' ?>><?= $number ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
    <?php endif; ?>
<?php endif; ?>
<?php View::end(); ?>

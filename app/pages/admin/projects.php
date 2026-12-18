<?php

declare(strict_types=1);

Auth::requireStaff();

$filters = ['' => 'All', 'published' => 'In the gallery', 'private' => 'Private', 'needs_consent' => 'No consent yet'];
$filter = array_key_exists(query_string('filter'), $filters) ? query_string('filter') : '';
$projects = Project::adminList($filter === '' ? null : $filter);
$canEdit = Auth::can('upload_files');

View::start('Projects', ['area' => 'admin']);
View::partial('admin-nav');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h2 mb-0">Projects</h1>
    <?php if ($canEdit): ?><a class="btn btn-primary" href="/admin/projects/edit">Add project</a><?php endif; ?>
</div>
<p class="text-body-secondary small">A project appears in the public gallery only when the client has given consent and the Super Administrator publishes it. Withdrawn consent removes it immediately.</p>
<ul class="nav nav-tabs mb-3">
    <?php foreach ($filters as $key => $text): ?>
        <li class="nav-item"><a class="nav-link<?= $filter === $key ? ' active" aria-current="page' : '' ?>" href="/admin/projects<?= $key === '' ? '' : '?filter=' . esc($key) ?>"><?= esc($text) ?></a></li>
    <?php endforeach; ?>
</ul>
<div class="table-responsive">
    <table class="table align-middle">
        <thead><tr>
            <th scope="col">Project</th><th scope="col">Client</th><th scope="col">Category</th>
            <th scope="col">Images</th><th scope="col">Consent</th><th scope="col">Gallery</th><th scope="col">Updated</th>
        </tr></thead>
        <tbody>
        <?php if ($projects === []): ?>
            <tr><td colspan="7" class="text-center text-body-secondary py-4">No projects here yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($projects as $project): ?>
            <tr>
                <td><a href="/admin/projects/view?id=<?= (int) $project['id'] ?>"><?= esc($project['title']) ?></a></td>
                <td><?= esc($project['company_name']) ?></td>
                <td><?= esc((string) ($project['category_name'] ?? '—')) ?></td>
                <td><?= (int) $project['image_count'] ?></td>
                <td><?= $project['has_consent'] ? '<span class="badge text-bg-success">Given</span>' : '<span class="badge text-bg-secondary">None</span>' ?></td>
                <td><?= $project['gallery_status'] === 'published' ? '<span class="badge text-bg-primary">Published</span>' : '<span class="badge text-bg-light">Private</span>' ?></td>
                <td><?= esc(format_date($project['updated_at'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php View::end(); ?>

<?php

declare(strict_types=1);

Auth::requireSuperAdmin();

$errors = [];
if (is_post()) {
    $categoryId = post_id('category_id');
    $name = Validators::text($_POST['name'] ?? null, 100);
    $position = Validators::integer($_POST['sort_order'] ?? '0');
    if ($name === null) {
        $errors['name'] = 'Enter a name (up to 100 characters).';
    }
    if ($position === null || $position < 0 || $position > 999) {
        $errors['sort_order'] = 'Order must be a number from 0 to 999.';
    }
    if ($errors === []) {
        // The slug is fixed when a category is created so existing gallery links keep working.
        $slug = Validators::slug($name, 120);
        try {
            if ($categoryId === null) {
                $newId = Database::insert('INSERT INTO gallery_categories (name, slug, sort_order) VALUES (:name, :slug, :sort_order)',
                    ['name' => $name, 'slug' => $slug, 'sort_order' => $position]);
                AuditLog::record('gallery_category.created', 'gallery_category', $newId, ['name' => $name]);
                flash('success', 'Category added.');
            } else {
                Database::execute('UPDATE gallery_categories SET name = :name, sort_order = :sort_order WHERE id = :id',
                    ['name' => $name, 'sort_order' => $position, 'id' => $categoryId]);
                AuditLog::record('gallery_category.updated', 'gallery_category', $categoryId, ['name' => $name]);
                flash('success', 'Category saved.');
            }
            redirect('/admin/gallery-categories');
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
            $errors['name'] = 'A category with this name already exists.';
        }
    }
    flash('danger', implode(' ', $errors));
    redirect('/admin/gallery-categories');
}

$categories = Database::fetchAll(
    'SELECT gc.id, gc.name, gc.slug, gc.sort_order, COUNT(p.id) AS project_count
     FROM gallery_categories gc LEFT JOIN projects p ON p.gallery_category_id = gc.id
     GROUP BY gc.id, gc.name, gc.slug, gc.sort_order ORDER BY gc.sort_order, gc.name'
);

View::start('Gallery categories', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2">Gallery categories</h1>
<p class="text-body-secondary small">Visitors filter the gallery by these. Categories with no published projects are hidden from the public filter. Categories are not deleted, so links and history stay valid.</p>
<div class="table-responsive">
<table class="table align-middle">
    <thead><tr><th scope="col">Name</th><th scope="col">Order</th><th scope="col">Address</th><th scope="col">Projects</th><th scope="col"><span class="visually-hidden">Save</span></th></tr></thead>
    <tbody>
    <?php foreach ($categories as $category): ?>
        <tr>
            <td><input form="cat-<?= (int) $category['id'] ?>" class="form-control form-control-sm" name="name" maxlength="100" aria-label="Name" value="<?= esc($category['name']) ?>"></td>
            <td style="width:7rem"><input form="cat-<?= (int) $category['id'] ?>" class="form-control form-control-sm" type="number" min="0" max="999" name="sort_order" aria-label="Order" value="<?= (int) $category['sort_order'] ?>"></td>
            <td class="small text-body-secondary">/gallery?category=<?= esc($category['slug']) ?></td>
            <td><?= (int) $category['project_count'] ?></td>
            <td>
                <form id="cat-<?= (int) $category['id'] ?>" method="post" action="/admin/gallery-categories">
                    <?= CSRF::field() ?><input type="hidden" name="category_id" value="<?= (int) $category['id'] ?>">
                    <button class="btn btn-sm btn-outline-primary">Save</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<form method="post" action="/admin/gallery-categories" class="row g-2 align-items-end" style="max-width:36rem">
    <?= CSRF::field() ?>
    <h2 class="h5 col-12">Add a category</h2>
    <div class="col-7"><label class="form-label" for="new_name">Name</label><input class="form-control" id="new_name" name="name" maxlength="100" required></div>
    <div class="col-3"><label class="form-label" for="new_order">Order</label><input class="form-control" type="number" min="0" max="999" id="new_order" name="sort_order" value="<?= count($categories) + 1 ?>"></div>
    <div class="col-2"><button class="btn btn-primary w-100">Add</button></div>
</form>
<?php View::end(); ?>

<?php

declare(strict_types=1);

Auth::requireStaff();
$canManage = Auth::can('manage_catalog');
$errors = [];
$failedAction = null;

if (is_post()) {
    if (!$canManage) {
        abort(403, 'You do not have permission to manage the catalog.');
    }
    $action = post_string('action');
    try {
        if ($action === 'save_category') {
            CatalogService::saveCategory(post_id('category_id'), $_POST, (int) Auth::id());
            flash('success', 'Category saved.');
            redirect('/admin/catalog');
        } elseif ($action === 'add_item') {
            $newId = CatalogService::saveItem(null, $_POST, (int) Auth::id());
            flash('success', 'Item added. Add any questions clients should answer when ordering it.');
            redirect('/admin/catalog/item?id=' . $newId);
        }
        abort(400, 'Unknown action.');
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
        $failedAction = $action;
    }
}

$tree = CatalogService::adminTree();
$values = is_post() ? $_POST : [];

View::start('Catalog', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2">Catalog</h1>
<p class="text-body-secondary small">What clients see under Services. Items and categories are never deleted: untick <em>Active</em> to hide them. Past orders keep the names, prices and answers they were placed with.</p>
<?php if (isset($errors['']) ): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>
<?php if ($failedAction === 'save_category' && $errors !== []): ?><div class="alert alert-danger" role="alert"><?= esc(implode(' ', $errors)) ?></div><?php endif; ?>

<?php foreach ($tree as $category): ?>
    <section class="card mb-3<?= $category['active'] ? '' : ' border-secondary opacity-75' ?>"><div class="card-body">
        <?php if ($canManage): ?>
            <form method="post" action="/admin/catalog" class="row g-2 align-items-end mb-3">
                <?= CSRF::field() ?><input type="hidden" name="category_id" value="<?= (int) $category['id'] ?>">
                <div class="col-md-3"><label class="form-label small" for="cn-<?= (int) $category['id'] ?>">Category</label><input class="form-control form-control-sm" id="cn-<?= (int) $category['id'] ?>" name="name" maxlength="150" value="<?= esc($category['name']) ?>"></div>
                <div class="col-md-5"><label class="form-label small" for="cd-<?= (int) $category['id'] ?>">Description</label><input class="form-control form-control-sm" id="cd-<?= (int) $category['id'] ?>" name="description" maxlength="1000" value="<?= esc((string) $category['description']) ?>"></div>
                <div class="col-md-1"><label class="form-label small" for="cs-<?= (int) $category['id'] ?>">Order</label><input class="form-control form-control-sm" id="cs-<?= (int) $category['id'] ?>" name="sort_order" inputmode="numeric" value="<?= (int) $category['sort_order'] ?>"></div>
                <div class="col-md-1"><div class="form-check"><input class="form-check-input" type="checkbox" id="ca-<?= (int) $category['id'] ?>" name="active" value="1"<?= $category['active'] ? ' checked' : '' ?>><label class="form-check-label small" for="ca-<?= (int) $category['id'] ?>">Active</label></div></div>
                <div class="col-md-2"><button class="btn btn-sm btn-outline-primary w-100" name="action" value="save_category">Save category</button></div>
            </form>
        <?php else: ?>
            <h2 class="h5"><?= esc($category['name']) ?><?= $category['active'] ? '' : ' <span class="badge text-bg-secondary">Inactive</span>' ?></h2>
        <?php endif; ?>
        <div class="table-responsive"><table class="table table-sm align-middle small mb-0">
            <thead><tr><th scope="col">Item</th><th scope="col">Pricing</th><th scope="col" class="text-end">Price</th><th scope="col">Unit</th><th scope="col">Ordered</th><th scope="col">Status</th></tr></thead>
            <tbody>
            <?php if ($category['items'] === []): ?><tr><td colspan="6" class="text-body-secondary">No items.</td></tr><?php endif; ?>
            <?php foreach ($category['items'] as $item): ?>
                <tr class="<?= $item['active'] ? '' : 'text-body-secondary' ?>">
                    <td><a href="/admin/catalog/item?id=<?= (int) $item['id'] ?>"><?= esc($item['name']) ?></a></td>
                    <td><?= esc(label($item['pricing_type'])) ?></td>
                    <td class="text-end"><?= esc(money($item['price'])) ?></td>
                    <td><?= esc($item['unit_label']) ?><?= (int) $item['min_quantity'] > 1 ? ' (min ' . (int) $item['min_quantity'] . ')' : '' ?></td>
                    <td><?= (int) $item['times_ordered'] ?></td>
                    <td><?= $item['active'] ? 'Active' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div></section>
<?php endforeach; ?>

<?php if ($canManage): ?>
<div class="row g-4 mt-1">
    <div class="col-lg-7">
        <form method="post" action="/admin/catalog" class="card" novalidate><div class="card-body row g-2">
            <?= CSRF::field() ?>
            <h2 class="h5 col-12">Add an item</h2>
            <?php $v = static fn (string $field, string $default = '') => $failedAction === 'add_item' ? old($values, $field) : esc($default); ?>
            <div class="col-md-6"><label class="form-label small" for="i_category">Category</label>
                <select class="form-select form-select-sm<?= invalid_class($errors, 'category_id') ?>" id="i_category" name="category_id"><option value="">Choose…</option>
                    <?php foreach ($tree as $category): ?><option value="<?= (int) $category['id'] ?>"<?= ($failedAction === 'add_item' && (string) ($values['category_id'] ?? '') === (string) $category['id']) ? ' selected' : '' ?>><?= esc($category['name']) ?></option><?php endforeach; ?>
                </select><?= field_error($errors, 'category_id') ?></div>
            <div class="col-md-6"><label class="form-label small" for="i_name">Name</label><input class="form-control form-control-sm<?= invalid_class($errors, 'name') ?>" id="i_name" name="name" maxlength="180" value="<?= $v('name') ?>"><?= field_error($errors, 'name') ?></div>
            <div class="col-12"><label class="form-label small" for="i_description">Description</label><textarea class="form-control form-control-sm" id="i_description" name="description" rows="2" maxlength="5000"><?= $v('description') ?></textarea></div>
            <div class="col-md-6"><label class="form-label small" for="i_pricing">Pricing</label>
                <select class="form-select form-select-sm<?= invalid_class($errors, 'pricing_type') ?>" id="i_pricing" name="pricing_type">
                    <?php foreach (CatalogService::PRICING_TYPES as $key => $text): ?><option value="<?= esc($key) ?>"<?= ($failedAction === 'add_item' && ($values['pricing_type'] ?? '') === $key) ? ' selected' : '' ?>><?= esc($text) ?></option><?php endforeach; ?>
                </select><?= field_error($errors, 'pricing_type') ?></div>
            <div class="col-md-6"><label class="form-label small" for="i_price">Price (KES; not needed for negotiated)</label><input class="form-control form-control-sm<?= invalid_class($errors, 'price') ?>" id="i_price" name="price" inputmode="decimal" value="<?= $v('price') ?>"><?= field_error($errors, 'price') ?></div>
            <div class="col-md-4"><label class="form-label small" for="i_unit">Unit</label><input class="form-control form-control-sm<?= invalid_class($errors, 'unit_label') ?>" id="i_unit" name="unit_label" maxlength="40" value="<?= $v('unit_label', 'item') ?>"><?= field_error($errors, 'unit_label') ?></div>
            <div class="col-md-4"><label class="form-label small" for="i_min">Minimum quantity</label><input class="form-control form-control-sm<?= invalid_class($errors, 'min_quantity') ?>" id="i_min" name="min_quantity" inputmode="numeric" value="<?= $v('min_quantity', '1') ?>"><?= field_error($errors, 'min_quantity') ?></div>
            <div class="col-md-4"><label class="form-label small" for="i_sort">Order</label><input class="form-control form-control-sm<?= invalid_class($errors, 'sort_order') ?>" id="i_sort" name="sort_order" inputmode="numeric" value="<?= $v('sort_order', '0') ?>"><?= field_error($errors, 'sort_order') ?></div>
            <div class="col-12"><button class="btn btn-primary btn-sm" name="action" value="add_item">Add item</button></div>
        </div></form>
    </div>
    <div class="col-lg-5">
        <form method="post" action="/admin/catalog" class="card"><div class="card-body row g-2">
            <?= CSRF::field() ?>
            <h2 class="h5 col-12">Add a category</h2>
            <div class="col-8"><label class="form-label small" for="n_name">Name</label><input class="form-control form-control-sm" id="n_name" name="name" maxlength="150"></div>
            <div class="col-4"><label class="form-label small" for="n_sort">Order</label><input class="form-control form-control-sm" id="n_sort" name="sort_order" inputmode="numeric" value="<?= (count($tree) + 1) * 10 ?>"></div>
            <div class="col-12"><label class="form-label small" for="n_desc">Description</label><input class="form-control form-control-sm" id="n_desc" name="description" maxlength="1000"></div>
            <div class="col-12"><button class="btn btn-outline-primary btn-sm" name="action" value="save_category">Add category</button></div>
        </div></form>
    </div>
</div>
<?php endif; ?>
<?php View::end(); ?>

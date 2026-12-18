<?php

declare(strict_types=1);

Auth::requireStaff();
$canManage = Auth::can('manage_catalog');
$itemId = is_post() ? post_id('item_id') : query_id('id');
$item = $itemId === null ? null : CatalogService::item($itemId);
if ($item === null) {
    abort(404, 'Catalog item not found.');
}
$errors = [];
$failedAction = null;
$failedSpec = null;

if (is_post()) {
    if (!$canManage) {
        abort(403, 'You do not have permission to manage the catalog.');
    }
    $action = post_string('action');
    try {
        match ($action) {
            'save_item' => CatalogService::saveItem((int) $item['id'], $_POST, (int) Auth::id()),
            'set_price' => CatalogService::setPrice((int) $item['id'], $_POST['new_price'] ?? null, (int) Auth::id()),
            'save_spec' => CatalogService::saveSpecification((int) $item['id'], post_id('spec_id'), $_POST, (int) Auth::id()),
            default => abort(400, 'Unknown action.'),
        };
        flash('success', match ($action) { 'save_item' => 'Item saved.', 'set_price' => 'Price updated. Earlier orders keep the price they were placed at.', default => 'Question saved.' });
        redirect('/admin/catalog/item?id=' . (int) $item['id']);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
        $failedAction = $action;
        $failedSpec = post_id('spec_id');
    }
}

$categories = Database::fetchAll('SELECT id, name, active FROM catalog_categories ORDER BY sort_order, name');
$prices = CatalogService::priceHistory((int) $item['id']);
$specifications = CatalogService::allSpecifications((int) $item['id']);
$values = $failedAction === 'save_item' ? $_POST : $item;
$readonly = $canManage ? '' : ' disabled';

View::start($item['name'] . ' · Catalog', ['area' => 'admin']);
View::partial('admin-nav');
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small"><li class="breadcrumb-item"><a href="/admin/catalog">Catalog</a></li><li class="breadcrumb-item active" aria-current="page"><?= esc($item['name']) ?></li></ol></nav>
<h1 class="h2"><?= esc($item['name']) ?><?= $item['active'] ? '' : ' <span class="badge text-bg-secondary fs-6 align-middle">Inactive</span>' ?></h1>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>
<?php if ($item['pricing_type'] !== 'negotiated' && $item['price'] === null): ?>
    <div class="alert alert-warning" role="alert">This item has no current price, so clients can only request a quotation for it. Set a price below.</div>
<?php endif; ?>

<div class="row g-4">
<div class="col-lg-7">
    <form method="post" action="/admin/catalog/item" class="card mb-4" novalidate><div class="card-body row g-2">
        <?= CSRF::field() ?><input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
        <h2 class="h5 col-12">Details</h2>
        <div class="col-md-6"><label class="form-label small" for="category_id">Category</label>
            <select class="form-select form-select-sm<?= invalid_class($errors, 'category_id') ?>" id="category_id" name="category_id"<?= $readonly ?>>
                <?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"<?= (string) $values['category_id'] === (string) $category['id'] ? ' selected' : '' ?>><?= esc($category['name']) ?><?= $category['active'] ? '' : ' (inactive)' ?></option><?php endforeach; ?>
            </select><?= field_error($errors, 'category_id') ?></div>
        <div class="col-md-6"><label class="form-label small" for="name">Name</label><input class="form-control form-control-sm<?= invalid_class($errors, 'name') ?>" id="name" name="name" maxlength="180" value="<?= esc((string) $values['name']) ?>"<?= $readonly ?>><?= field_error($errors, 'name') ?></div>
        <div class="col-12"><label class="form-label small" for="description">Description</label><textarea class="form-control form-control-sm" id="description" name="description" rows="3" maxlength="5000"<?= $readonly ?>><?= esc((string) $values['description']) ?></textarea></div>
        <div class="col-md-4"><label class="form-label small" for="pricing_type">Pricing</label>
            <select class="form-select form-select-sm<?= invalid_class($errors, 'pricing_type') ?>" id="pricing_type" name="pricing_type"<?= $readonly ?>>
                <?php foreach (CatalogService::PRICING_TYPES as $key => $text): ?><option value="<?= esc($key) ?>"<?= $values['pricing_type'] === $key ? ' selected' : '' ?>><?= esc($text) ?></option><?php endforeach; ?>
            </select><?= field_error($errors, 'pricing_type') ?></div>
        <div class="col-md-3"><label class="form-label small" for="unit_label">Unit</label><input class="form-control form-control-sm<?= invalid_class($errors, 'unit_label') ?>" id="unit_label" name="unit_label" maxlength="40" value="<?= esc((string) $values['unit_label']) ?>"<?= $readonly ?>><?= field_error($errors, 'unit_label') ?></div>
        <div class="col-md-3"><label class="form-label small" for="min_quantity">Min. quantity</label><input class="form-control form-control-sm<?= invalid_class($errors, 'min_quantity') ?>" id="min_quantity" name="min_quantity" inputmode="numeric" value="<?= esc((string) $values['min_quantity']) ?>"<?= $readonly ?>><?= field_error($errors, 'min_quantity') ?></div>
        <div class="col-md-2"><label class="form-label small" for="sort_order">Order</label><input class="form-control form-control-sm<?= invalid_class($errors, 'sort_order') ?>" id="sort_order" name="sort_order" inputmode="numeric" value="<?= esc((string) $values['sort_order']) ?>"<?= $readonly ?>><?= field_error($errors, 'sort_order') ?></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="active" name="active" value="1"<?= ($values['active'] ?? '') == '1' ? ' checked' : '' ?><?= $readonly ?>><label class="form-check-label small" for="active">Active (shown to clients)</label></div></div>
        <?php if ($canManage): ?><div class="col-12"><button class="btn btn-primary btn-sm" name="action" value="save_item">Save details</button></div><?php endif; ?>
    </div></form>

    <section class="card"><div class="card-body">
        <h2 class="h5">Questions asked when ordering</h2>
        <p class="small text-body-secondary">Retired questions (untick <em>Active</em>) stay so past orders still make sense.</p>
        <?php
        $specForm = static function (?array $spec) use ($item, $errors, $failedAction, $failedSpec, $readonly, $canManage): void {
            $mine = $failedAction === 'save_spec' && $failedSpec === ($spec === null ? null : (int) $spec['id']);
            $err = $mine ? $errors : [];
            $v = $mine ? $_POST : ($spec ?? ['label' => '', 'field_type' => 'text', 'choices' => [], 'required' => 0, 'help_text' => '', 'sort_order' => 0, 'active' => 1]);
            $choices = is_array($v['choices'] ?? null) ? implode("\n", $v['choices']) : (string) ($v['choices'] ?? '');
            $p = $spec === null ? 'new' : 's' . (int) $spec['id'];
            ?>
            <form method="post" action="/admin/catalog/item" class="row g-2 border rounded p-2 mb-2<?= $spec !== null && !$spec['active'] ? ' opacity-75' : '' ?>" novalidate>
                <?= CSRF::field() ?><input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                <?php if ($spec !== null): ?><input type="hidden" name="spec_id" value="<?= (int) $spec['id'] ?>"><?php endif; ?>
                <?php if (isset($err[''])): ?><div class="col-12 text-danger small"><?= esc($err['']) ?></div><?php endif; ?>
                <div class="col-md-5"><label class="form-label small" for="<?= $p ?>-label">Question</label><input class="form-control form-control-sm<?= invalid_class($err, 'label') ?>" id="<?= $p ?>-label" name="label" maxlength="150" value="<?= esc((string) $v['label']) ?>"<?= $readonly ?>><?= field_error($err, 'label') ?></div>
                <div class="col-md-3"><label class="form-label small" for="<?= $p ?>-type">Answer type</label>
                    <select class="form-select form-select-sm<?= invalid_class($err, 'field_type') ?>" id="<?= $p ?>-type" name="field_type"<?= $readonly ?>>
                        <?php foreach (CatalogService::FIELD_TYPES as $key => $text): ?><option value="<?= esc($key) ?>"<?= ($v['field_type'] ?? '') === $key ? ' selected' : '' ?>><?= esc($text) ?></option><?php endforeach; ?>
                    </select><?= field_error($err, 'field_type') ?></div>
                <div class="col-md-2"><label class="form-label small" for="<?= $p ?>-sort">Order</label><input class="form-control form-control-sm<?= invalid_class($err, 'sort_order') ?>" id="<?= $p ?>-sort" name="sort_order" inputmode="numeric" value="<?= esc((string) ($v['sort_order'] ?? '0')) ?>"<?= $readonly ?>><?= field_error($err, 'sort_order') ?></div>
                <div class="col-md-2 small">
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="<?= $p ?>-req" name="required" value="1"<?= ($v['required'] ?? '') == '1' ? ' checked' : '' ?><?= $readonly ?>><label class="form-check-label" for="<?= $p ?>-req">Required</label></div>
                    <?php if ($spec !== null): ?><div class="form-check"><input class="form-check-input" type="checkbox" id="<?= $p ?>-act" name="active" value="1"<?= ($v['active'] ?? '') == '1' ? ' checked' : '' ?><?= $readonly ?>><label class="form-check-label" for="<?= $p ?>-act">Active</label></div><?php endif; ?>
                </div>
                <div class="col-md-6"><label class="form-label small" for="<?= $p ?>-choices">Choices (for a choice list, one per line)</label><textarea class="form-control form-control-sm<?= invalid_class($err, 'choices') ?>" id="<?= $p ?>-choices" name="choices" rows="3"<?= $readonly ?>><?= esc($choices) ?></textarea><?= field_error($err, 'choices') ?></div>
                <div class="col-md-6"><label class="form-label small" for="<?= $p ?>-help">Help text (optional)</label><input class="form-control form-control-sm<?= invalid_class($err, 'help_text') ?>" id="<?= $p ?>-help" name="help_text" maxlength="255" value="<?= esc((string) ($v['help_text'] ?? '')) ?>"<?= $readonly ?>><?= field_error($err, 'help_text') ?>
                    <?php if ($canManage): ?><button class="btn btn-sm btn-outline-primary mt-2" name="action" value="save_spec"><?= $spec === null ? 'Add question' : 'Save question' ?></button><?php endif; ?></div>
            </form>
            <?php
        };
        if ($specifications === [] && !$canManage): ?><p class="text-body-secondary small mb-0">No questions.</p><?php endif;
        foreach ($specifications as $spec) { $specForm($spec); }
        if ($canManage) { echo '<h3 class="h6 mt-3">Add a question</h3>'; $specForm(null); }
        ?>
    </div></section>
</div>

<div class="col-lg-5">
    <section class="card"><div class="card-body">
        <h2 class="h5">Price</h2>
        <p class="mb-2">Current: <strong><?= esc($item['price'] === null ? 'none' : money($item['price'])) ?></strong> <?= $item['price'] === null ? '' : 'per ' . esc($item['unit_label']) ?></p>
        <?php if ($canManage): ?>
            <form method="post" action="/admin/catalog/item" class="mb-3" novalidate>
                <?= CSRF::field() ?><input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                <label class="form-label small" for="new_price">New price (KES)<?= $item['pricing_type'] === 'negotiated' ? '; leave empty to remove' : '' ?></label>
                <div class="input-group input-group-sm">
                    <input class="form-control<?= invalid_class($errors, 'new_price') ?>" id="new_price" name="new_price" inputmode="decimal" value="<?= $failedAction === 'set_price' ? old($_POST, 'new_price') : '' ?>">
                    <button class="btn btn-outline-primary" name="action" value="set_price">Change price</button>
                </div>
                <?= field_error($errors, 'new_price') ?>
                <div class="form-text">Applies to new orders only. Existing orders and quotations keep their prices.</div>
            </form>
        <?php endif; ?>
        <h3 class="h6">History</h3>
        <?php if ($prices === []): ?><p class="small text-body-secondary mb-0">No prices recorded.</p><?php else: ?>
        <table class="table table-sm small mb-0">
            <thead><tr><th scope="col" class="text-end">Amount</th><th scope="col">From</th><th scope="col">Until</th><th scope="col">By</th></tr></thead>
            <tbody><?php foreach ($prices as $price): ?>
                <tr<?= $price['effective_to'] === null ? ' class="fw-semibold"' : '' ?>><td class="text-end"><?= esc(money($price['amount'])) ?></td><td><?= esc(format_datetime($price['effective_from'])) ?></td><td><?= $price['effective_to'] === null ? 'current' : esc(format_datetime($price['effective_to'])) ?></td><td><?= esc((string) ($price['created_by_name'] ?? '—')) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table>
        <?php endif; ?>
    </div></section>
</div>
</div>
<?php View::end(); ?>

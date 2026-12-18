<?php

declare(strict_types=1);

// Staff enter an order or quotation request for a client who asked by phone, WhatsApp or in person.
Auth::requirePermission('manage_orders');

$companyId = is_post() ? post_id('company_id') : query_id('company');
$company = $companyId === null ? null : Company::find($companyId);
if ($company !== null && ((bool) $company['is_studio'] || $company['status'] === 'archived')) {
    $company = null;
}
$itemId = is_post() ? post_id('item_id') : query_id('item');
$item = $itemId === null ? null : Catalog::activeItem($itemId);
$specifications = $item === null ? [] : Catalog::specifications((int) $item['id']);
$canOrderDirect = $item !== null && Catalog::isDirectOrderable($item);
$errors = [];
$values = [];

if (is_post()) {
    $values = $_POST;
    if ($company === null) {
        $errors[''] = 'Choose the client.';
    } else {
        $account = Database::fetchOne("SELECT id FROM users WHERE company_id = :id AND role = 'client'", ['id' => (int) $company['id']]);
        try {
            $result = OrderService::submit($_POST, $_FILES['files'] ?? null, null,
                ['company_id' => (int) $company['id'], 'client_user_id' => $account === null ? null : (int) $account['id'], 'staff_id' => (int) Auth::id()]);
            flash('success', 'Order ' . Order::reference($result['order_id']) . ' created for ' . $company['name'] . '.');
            redirect('/admin/orders/view?id=' . $result['order_id']);
        } catch (ValidationException $exception) {
            $errors = $exception->errors;
        } catch (UploadException $exception) {
            $errors = ['files' => $exception->getMessage()];
        }
    }
}

$companies = Company::clients();
$catalog = Catalog::categoriesWithItems();

View::start('New order', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2">New order for a client</h1>
<p class="text-body-secondary">For requests that came in by phone, WhatsApp, email or in person. The order is recorded as entered by you.</p>

<form method="get" action="/admin/orders/new" class="row g-2 align-items-end mb-4">
    <div class="col-md-5">
        <label class="form-label" for="company">Client</label>
        <select class="form-select" id="company" name="company" required>
            <option value="">Choose…</option>
            <?php foreach ($companies as $option): ?>
                <option value="<?= (int) $option['id'] ?>"<?= $company !== null && (int) $company['id'] === (int) $option['id'] ? ' selected' : '' ?>><?= esc($option['name']) ?><?= $option['status'] === 'unverified' ? ' (unverified)' : '' ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-5">
        <label class="form-label" for="item">Service</label>
        <select class="form-select" id="item" name="item">
            <option value="">Something else (describe it)</option>
            <?php foreach ($catalog as $category): ?>
                <optgroup label="<?= esc($category['name']) ?>">
                    <?php foreach ($category['items'] as $option): ?>
                        <option value="<?= (int) $option['id'] ?>"<?= $item !== null && (int) $item['id'] === (int) $option['id'] ? ' selected' : '' ?>><?= esc($option['name']) ?> · <?= esc(Catalog::priceLabel($option)) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2"><button class="btn btn-outline-primary w-100"><?= $company === null ? 'Continue' : 'Change' ?></button></div>
</form>

<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>
<?php if ($company !== null): ?>
<form method="post" action="/admin/orders/new" enctype="multipart/form-data" class="card" novalidate><div class="card-body">
    <?= CSRF::field() ?>
    <input type="hidden" name="company_id" value="<?= (int) $company['id'] ?>">
    <?php if ($item !== null): ?><input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>"><?php endif; ?>
    <h2 class="h5"><?= esc($company['name']) ?>: <?= esc($item['name'] ?? 'custom request') ?></h2>
    <?php if ($canOrderDirect): ?>
        <fieldset class="mb-3">
            <legend class="form-label">Type</legend>
            <div class="form-check"><input class="form-check-input" type="radio" name="order_type" id="t_direct" value="direct"<?= ($values['order_type'] ?? 'direct') === 'direct' ? ' checked' : '' ?>><label class="form-check-label" for="t_direct">Direct order at <?= esc(money($item['price'])) ?> per <?= esc($item['unit_label']) ?></label></div>
            <div class="form-check"><input class="form-check-input" type="radio" name="order_type" id="t_quote" value="quotation"<?= ($values['order_type'] ?? '') === 'quotation' ? ' checked' : '' ?>><label class="form-check-label" for="t_quote">Quotation request</label></div>
        </fieldset>
    <?php endif; ?>
    <?php if ($item === null): ?>
        <div class="mb-3">
            <label class="form-label" for="title">Title</label>
            <input class="form-control<?= invalid_class($errors, 'title') ?>" id="title" name="title" maxlength="255" value="<?= old($values, 'title') ?>">
            <?= field_error($errors, 'title') ?>
        </div>
    <?php else: ?>
        <div class="mb-3" style="max-width:14rem">
            <label class="form-label" for="quantity">Quantity (<?= esc($item['unit_label']) ?>)</label>
            <input class="form-control<?= invalid_class($errors, 'quantity') ?>" type="number" id="quantity" name="quantity" min="<?= (int) $item['min_quantity'] ?>" value="<?= old($values, 'quantity') ?: (int) $item['min_quantity'] ?>">
            <?= field_error($errors, 'quantity') ?>
        </div>
        <?php foreach ($specifications as $specification): ?>
            <?php $field = 'spec_' . $specification['id']; $name = 'spec[' . (int) $specification['id'] . ']'; $current = (string) ($values['spec'][$specification['id']] ?? ''); ?>
            <div class="mb-3">
                <?php if ($specification['field_type'] === 'boolean'): ?>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="<?= esc($field) ?>" name="<?= esc($name) ?>" value="1"<?= $current === '1' ? ' checked' : '' ?>><label class="form-check-label" for="<?= esc($field) ?>"><?= esc($specification['label']) ?></label></div>
                <?php else: ?>
                    <label class="form-label" for="<?= esc($field) ?>"><?= esc($specification['label']) ?><?= $specification['required'] ? '' : ' (optional)' ?></label>
                    <?php if ($specification['field_type'] === 'choice'): ?>
                        <select class="form-select<?= invalid_class($errors, $field) ?>" id="<?= esc($field) ?>" name="<?= esc($name) ?>"><option value="">Choose…</option>
                            <?php foreach ($specification['choices'] as $choice): ?><option<?= $current === $choice ? ' selected' : '' ?>><?= esc($choice) ?></option><?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input class="form-control<?= invalid_class($errors, $field) ?>" id="<?= esc($field) ?>" name="<?= esc($name) ?>" <?= $specification['field_type'] === 'number' ? 'type="number" min="0"' : 'maxlength="500"' ?> value="<?= esc($current) ?>">
                    <?php endif; ?>
                    <?= field_error($errors, $field) ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
    <div class="mb-3">
        <label class="form-label" for="brief">Brief (what the client asked for)</label>
        <textarea class="form-control<?= invalid_class($errors, 'brief') ?>" id="brief" name="brief" rows="6" maxlength="10000"><?= old($values, 'brief') ?></textarea>
        <?= field_error($errors, 'brief') ?>
    </div>
    <div class="mb-3">
        <label class="form-label" for="files">Files the client sent (optional)</label>
        <input class="form-control<?= invalid_class($errors, 'files') ?>" type="file" id="files" name="files[]" multiple accept="<?= esc(FileStorage::acceptAttribute('staff')) ?>">
        <?= field_error($errors, 'files') ?>
    </div>
    <button class="btn btn-primary">Create order</button>
</div></form>
<?php endif; ?>
<?php View::end(); ?>

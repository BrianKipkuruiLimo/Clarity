<?php

declare(strict_types=1);

// The client continuity record as staff see it. All designers can view it (D-036).
Auth::requireStaff();

$companyId = is_post() ? post_id('company_id') : query_id('id');
$company = $companyId === null ? null : Company::find($companyId);
if ($company === null || (bool) $company['is_studio']) {
    abort(404, 'That client could not be found.');
}
$companyId = (int) $company['id'];
$errors = [];
$failedAction = null;

if (is_post()) {
    $action = post_string('action');
    if (!in_array($action, ['upload_asset', 'delete_file', 'verify', 'merge'], true)) {
        abort(400, 'Unknown action.');
    }
    if ($action === 'upload_asset' ? !Auth::can('upload_files') : !Auth::isSuperAdmin()) {
        abort(403, 'You do not have permission to do that.');
    }
    try {
        if ($action === 'verify') {
            CompanyService::verify($companyId, (int) Auth::id());
            flash('success', 'Client verified. Issue an access code so they can sign in.');
            redirect('/admin/clients/view?id=' . $companyId);
        }
        if ($action === 'merge') {
            $targetId = post_id('target_company_id');
            if ($targetId === null) {
                throw ValidationException::single('target_company_id', 'Choose the client account to merge into.');
            }
            $moved = CompanyService::merge($companyId, $targetId, (int) Auth::id());
            flash('success', 'Merged: ' . $moved . ' order' . ($moved === 1 ? '' : 's') . ' moved into this account. The visitor record is archived.');
            redirect('/admin/clients/view?id=' . $targetId);
        }
        if ($action === 'upload_asset') {
            ClientFileService::upload($companyId, null, $_POST, $_FILES['file'] ?? null, (int) Auth::id());
            flash('success', 'Brand asset uploaded.');
        } else {
            ClientFileService::softDelete((int) post_id('file_id'), $companyId, $_POST['delete_reason'] ?? null, (int) Auth::id());
            flash('success', 'File removed from the record. The stored copy is kept.');
        }
        redirect('/admin/clients/view?id=' . $companyId);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
        $failedAction = $action;
    } catch (UploadException $exception) {
        $errors = ['file' => $exception->getMessage()];
        $failedAction = $action;
    }
}

$account = Database::fetchOne("SELECT id, name, email, phone, status, last_login_at FROM users WHERE company_id = :id AND role = 'client'", ['id' => $companyId]);
$orders = Database::fetchAll(
    "SELECT o.id, o.title, o.status, o.order_type, o.agreed_amount, o.currency, o.created_at,
            COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.order_id = o.id AND p.status = 'confirmed'), 0) AS paid
     FROM orders o WHERE o.company_id = :id ORDER BY o.created_at DESC",
    ['id' => $companyId]
);
$owedCents = 0;
foreach ($orders as $order) {
    if ($order['agreed_amount'] !== null) {
        $owedCents += max(0, amount_to_cents((string) $order['agreed_amount']) - amount_to_cents((string) $order['paid']));
    }
}
$projects = Project::forCompany($companyId);
$assets = ClientFileService::groupVersions(ClientFileService::brandAssets($companyId, false));
$values = is_post() ? $_POST : [];

View::start($company['name'], ['area' => 'admin']);
View::partial('admin-nav');
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h2 mb-1"><?= esc($company['name']) ?></h1>
        <p class="text-body-secondary mb-0">Client since <?= esc(format_date($company['created_at'])) ?>
            <?= $company['status'] === 'unverified' ? ' · <span class="badge text-bg-warning">Unverified visitor</span>' : '' ?></p>
    </div>
    <div class="text-end">
        <p class="fs-5 mb-1">Balance due: <strong><?= esc(money(cents_to_amount($owedCents))) ?></strong></p>
        <?php if (Auth::isSuperAdmin() && $company['status'] !== 'archived'): ?><a class="btn btn-sm btn-outline-secondary" href="/admin/clients/edit?id=<?= $companyId ?>">Edit details</a><?php endif; ?>
        <?php if (Auth::can('manage_orders') && $company['status'] !== 'archived'): ?><a class="btn btn-sm btn-outline-primary" href="/admin/orders/new?company=<?= $companyId ?>">New order</a><?php endif; ?>
    </div>
</div>
<?php if ($company['status'] === 'archived'): ?>
    <div class="alert alert-secondary">This record is archived. It is kept for history only.</div>
<?php endif; ?>
<?php if (Auth::isSuperAdmin() && $company['status'] === 'unverified'): ?>
    <section class="card border-warning mb-4" id="merge"><div class="card-body">
        <h2 class="h5">Unverified visitor</h2>
        <p class="small">This record was created by a quotation request from someone without an account. After confirming who they are by phone or WhatsApp, either:</p>
        <div class="row g-3">
            <div class="col-md-5">
                <form method="post" action="/admin/clients/view" data-confirm="Mark this visitor as a verified client?">
                    <?= CSRF::field() ?><input type="hidden" name="company_id" value="<?= $companyId ?>">
                    <p class="small mb-2"><strong>They are a new client:</strong> verify this record, then issue them an access code.</p>
                    <button class="btn btn-sm btn-outline-primary" name="action" value="verify">Verify as a new client</button>
                </form>
            </div>
            <div class="col-md-7">
                <form method="post" action="/admin/clients/view" data-confirm="Move this visitor's orders and files into the chosen account? The visitor record will be archived. This cannot be undone from the screen.">
                    <?= CSRF::field() ?><input type="hidden" name="company_id" value="<?= $companyId ?>">
                    <p class="small mb-2"><strong>They already have an account:</strong> move this visitor's orders and files into it.</p>
                    <?php $mergeInto = is_post() ? post_id('target_company_id') : query_id('merge_into'); ?>
                    <div class="input-group input-group-sm">
                        <label class="visually-hidden" for="target_company_id">Existing client</label>
                        <select class="form-select<?= invalid_class($errors, 'target_company_id') ?>" id="target_company_id" name="target_company_id">
                            <option value="">Choose the existing client…</option>
                            <?php foreach (Company::clients() as $option): ?>
                                <?php if ((int) $option['id'] === $companyId || $option['status'] !== 'active') { continue; } ?>
                                <option value="<?= (int) $option['id'] ?>"<?= $mergeInto === (int) $option['id'] ? ' selected' : '' ?>><?= esc($option['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-outline-danger" name="action" value="merge">Merge</button>
                    </div>
                    <?= field_error($errors, 'target_company_id') ?>
                </form>
            </div>
        </div>
    </div></section>
<?php endif; ?>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>

<div class="row g-4">
<div class="col-lg-8">
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Orders</h2>
        <?php if ($orders === []): ?><p class="text-body-secondary mb-0">No orders yet.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-sm align-middle small mb-0">
            <thead><tr><th scope="col">Order</th><th scope="col">Stage</th><th scope="col" class="text-end">Agreed</th><th scope="col" class="text-end">Paid</th><th scope="col">Received</th></tr></thead>
            <tbody>
            <?php foreach ($orders as $order): ?>
                <tr><td><a href="/admin/orders/view?id=<?= (int) $order['id'] ?>"><?= esc(Order::reference((int) $order['id'])) ?></a> <?= esc($order['title']) ?></td>
                    <td><?= esc(Order::statusLabel($order['status'])) ?></td>
                    <td class="text-end"><?= esc(money($order['agreed_amount'], $order['currency'])) ?></td>
                    <td class="text-end"><?= esc(money((string) $order['paid'], $order['currency'])) ?></td>
                    <td><?= esc(format_date($order['created_at'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div></section>

    <section class="card mb-4" aria-labelledby="assets-heading"><div class="card-body">
        <h2 class="h5" id="assets-heading">Brand assets</h2>
        <p class="small text-body-secondary">Logos, colour guides, fonts and other files that belong to the client rather than one order.</p>
        <?php if (isset($errors['delete_reason'])): ?><div class="text-danger small mb-2" role="alert"><?= esc($errors['delete_reason']) ?></div><?php endif; ?>
        <?php if ($assets === []): ?><p class="text-body-secondary">None yet.</p><?php endif; ?>
        <?php foreach ($assets as $group): ?>
            <?php $latest = $group['latest']; ?>
            <div class="border-top pt-2 mt-2">
                <p class="mb-1"><a href="/admin/files/download?id=<?= (int) $latest['id'] ?>"><?= esc((string) ($latest['title'] ?? $latest['original_name'])) ?></a>
                    <?php if ((int) $latest['version_no'] > 1): ?><span class="badge text-bg-info">v<?= (int) $latest['version_no'] ?></span><?php endif; ?>
                    <?php if (!$latest['client_visible']): ?><span class="badge text-bg-secondary">Staff only</span><?php endif; ?></p>
                <p class="small text-body-secondary mb-1"><?= esc($latest['original_name']) ?> · <?= esc(format_bytes((int) $latest['size_bytes'])) ?> · <?= esc(format_datetime($latest['created_at'])) ?></p>
                <?php if (count($group['versions']) > 1): ?>
                    <details class="small"><summary>Earlier versions (<?= count($group['versions']) - 1 ?>)</summary><ul class="mb-1">
                        <?php foreach (array_slice($group['versions'], 1) as $version): ?>
                            <li><a href="/admin/files/download?id=<?= (int) $version['id'] ?>">v<?= (int) $version['version_no'] ?>: <?= esc($version['original_name']) ?></a></li>
                        <?php endforeach; ?>
                    </ul></details>
                <?php endif; ?>
                <?php if (Auth::isSuperAdmin()): ?>
                    <details class="small"><summary class="text-danger">Remove the latest version</summary>
                        <form method="post" action="/admin/clients/view" class="d-flex gap-2 mt-1" data-confirm="Remove this file from the record? The stored copy is kept.">
                            <?= CSRF::field() ?><input type="hidden" name="company_id" value="<?= $companyId ?>"><input type="hidden" name="file_id" value="<?= (int) $latest['id'] ?>">
                            <label class="visually-hidden" for="del-<?= (int) $latest['id'] ?>">Reason</label>
                            <input class="form-control form-control-sm" id="del-<?= (int) $latest['id'] ?>" name="delete_reason" maxlength="255" placeholder="Reason" required>
                            <button class="btn btn-sm btn-outline-danger" name="action" value="delete_file">Remove</button>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if (Auth::can('upload_files')): ?>
            <details class="border rounded p-3 mt-3"<?= $failedAction === 'upload_asset' ? ' open' : '' ?>>
                <summary class="fw-semibold">Upload a brand asset</summary>
                <form method="post" action="/admin/clients/view" enctype="multipart/form-data" class="row g-2 mt-2" novalidate>
                    <?= CSRF::field() ?><input type="hidden" name="company_id" value="<?= $companyId ?>">
                    <div class="col-md-6">
                        <label class="form-label small" for="asset_title">Title</label>
                        <input class="form-control form-control-sm<?= invalid_class($errors, 'title') ?>" id="asset_title" name="title" maxlength="255" placeholder="e.g. Primary logo (full colour)" value="<?= $failedAction === 'upload_asset' ? old($values, 'title') : '' ?>">
                        <?= field_error($errors, 'title') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="asset_version_of">New version of (optional)</label>
                        <select class="form-select form-select-sm<?= invalid_class($errors, 'version_of') ?>" id="asset_version_of" name="version_of">
                            <option value="">No, a new asset</option>
                            <?php foreach ($assets as $group): ?><option value="<?= (int) $group['latest']['id'] ?>"><?= esc((string) ($group['latest']['title'] ?? $group['latest']['original_name'])) ?> (v<?= (int) $group['latest']['version_no'] ?>)</option><?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'version_of') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="asset_file">File (up to <?= esc(format_bytes(FileStorage::maxBytes('staff'))) ?>)</label>
                        <input class="form-control form-control-sm<?= invalid_class($errors, 'file') ?>" type="file" id="asset_file" name="file" accept="<?= esc(FileStorage::acceptAttribute('staff')) ?>">
                        <?= field_error($errors, 'file') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="asset_note">Note (optional)</label>
                        <input class="form-control form-control-sm" id="asset_note" name="note" maxlength="1000">
                    </div>
                    <div class="col-12 form-check ms-1">
                        <input class="form-check-input" type="checkbox" id="asset_client_visible" name="client_visible" value="1" checked>
                        <label class="form-check-label small" for="asset_client_visible">Show in the client's account</label>
                    </div>
                    <div class="col-12"><button class="btn btn-sm btn-primary" name="action" value="upload_asset">Upload</button></div>
                </form>
            </details>
        <?php endif; ?>
    </div></section>
</div>
<div class="col-lg-4">
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Details</h2>
        <dl class="row small mb-0">
            <dt class="col-4">Contact</dt><dd class="col-8"><?= esc((string) ($company['contact_name'] ?? '—')) ?></dd>
            <dt class="col-4">Phone</dt><dd class="col-8"><?= esc((string) ($company['phone'] ?? '—')) ?></dd>
            <dt class="col-4">Email</dt><dd class="col-8"><?= esc((string) ($company['email'] ?? '—')) ?></dd>
            <dt class="col-4">Address</dt><dd class="col-8"><?= $company['address'] !== null ? nl2br(esc($company['address'])) : '—' ?></dd>
        </dl>
    </div></section>
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Account</h2>
        <?php if ($account === null): ?><p class="small mb-0">No sign-in account yet.</p><?php else: ?>
            <p class="small mb-1"><?= esc($account['name']) ?> · <?= esc(label($account['status'])) ?></p>
            <p class="small mb-0">Last sign-in: <?= esc(format_datetime($account['last_login_at'])) ?></p>
            <?php if (Auth::isSuperAdmin() && $account['status'] !== 'disabled'): ?><p class="small mt-2 mb-0"><a href="/admin/access-codes?user=<?= (int) $account['id'] ?>">Issue an access code</a></p><?php endif; ?>
        <?php endif; ?>
    </div></section>
    <section class="card"><div class="card-body">
        <h2 class="h5">Projects</h2>
        <?php if ($projects === []): ?><p class="small mb-0 text-body-secondary">None.</p><?php endif; ?>
        <ul class="small mb-0 ps-3">
            <?php foreach ($projects as $project): ?><li><a href="/admin/projects/view?id=<?= (int) $project['id'] ?>"><?= esc($project['title']) ?></a><?= $project['gallery_status'] === 'published' ? ' · in gallery' : '' ?></li><?php endforeach; ?>
        </ul>
    </div></section>
</div>
</div>
<?php View::end(); ?>

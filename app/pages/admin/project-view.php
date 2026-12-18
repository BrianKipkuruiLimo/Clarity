<?php

declare(strict_types=1);

Auth::requireStaff();

$projectId = is_post() ? post_id('id') : query_id('id');
$project = $projectId === null ? null : Project::find($projectId);
if ($project === null) {
    abort(404, 'That project could not be found.');
}
$projectId = (int) $project['id'];
$canEdit = Auth::can('upload_files');
$isSuperAdmin = Auth::isSuperAdmin();
$errors = [];

if (is_post()) {
    $action = post_string('action');
    // Each action checks its own permission on the server (D-036); the buttons are only hidden.
    $required = match ($action) {
        'add_images', 'update_image', 'remove_image' => 'upload_files',
        'record_consent', 'withdraw_consent', 'publish', 'unpublish' => 'super_admin',
        default => null,
    };
    if ($required === null) {
        abort(400, 'Unknown action.');
    }
    if ($required === 'super_admin' ? !$isSuperAdmin : !$canEdit) {
        abort(403, 'You do not have permission to do that.');
    }
    try {
        $actorId = (int) Auth::id();
        switch ($action) {
            case 'add_images':
                $count = ProjectService::addImages($projectId, $_FILES['images'] ?? null, $_POST['alt_text'] ?? null, $actorId);
                flash('success', $count === 1 ? 'Image added.' : $count . ' images added.');
                break;
            case 'update_image':
                ProjectService::updateImage($projectId, (int) post_id('image_id'), $_POST['alt_text'] ?? null, $_POST['caption'] ?? null, $_POST['sort_order'] ?? null);
                flash('success', 'Image details saved.');
                break;
            case 'remove_image':
                ProjectService::removeImage($projectId, (int) post_id('image_id'), $actorId);
                flash('success', 'Image removed from the project. The file is kept in the record.');
                break;
            case 'record_consent':
                ConsentService::recordByStaff($projectId, $_POST, $_FILES['evidence'] ?? null, $actorId);
                flash('success', 'Consent recorded. You can now publish the project.');
                break;
            case 'withdraw_consent':
                ConsentService::withdraw($projectId, null, $_POST['note'] ?? null, $actorId);
                flash('success', 'Consent withdrawn. The project is no longer in the gallery.');
                break;
            case 'publish':
                ProjectService::publish($projectId, $actorId);
                flash('success', 'Published. The project is now in the public gallery.');
                break;
            case 'unpublish':
                ProjectService::unpublish($projectId, 'unpublished by staff');
                flash('success', 'The project was removed from the gallery.');
                break;
        }
        redirect('/admin/projects/view?id=' . $projectId);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
        $failedAction = $action;
    } catch (UploadException $exception) {
        $errors = ['' => $exception->getMessage()];
        $failedAction = $action;
    }
    $project = Project::find($projectId);
}

$images = Project::images($projectId);
$specifications = Project::specifications($projectId);
$consent = Project::activeConsent($projectId);
$consentHistory = Project::consentHistory($projectId);
$publicationHistory = Project::publicationHistory($projectId);
$blockers = ProjectService::publishBlockers($project);
$values = is_post() ? $_POST : [];
$channelLabels = ['whatsapp' => 'WhatsApp', 'phone' => 'Phone call', 'email' => 'Email', 'in_person' => 'In person', 'other' => 'Other'];

View::start($project['title'], ['area' => 'admin']);
View::partial('admin-nav');
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="/admin/projects">Projects</a></li>
    <li class="breadcrumb-item active" aria-current="page"><?= esc($project['title']) ?></li>
</ol></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h2 mb-1"><?= esc($project['title']) ?></h1>
        <p class="text-body-secondary mb-0">For <?= esc($project['company_name']) ?> · <?= esc((string) ($project['category_name'] ?? 'No category')) ?>
            <?= $project['completed_on'] !== null ? ' · completed ' . esc(format_date($project['completed_on'])) : '' ?></p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="/project?slug=<?= esc(rawurlencode($project['slug'])) ?>"><?= $project['gallery_status'] === 'published' ? 'View in gallery' : 'Preview' ?></a>
        <?php if ($canEdit): ?><a class="btn btn-outline-primary" href="/admin/projects/edit?id=<?= $projectId ?>">Edit details</a><?php endif; ?>
    </div>
</div>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>

<div class="row g-4">
<div class="col-lg-7">
    <section class="card mb-4" aria-labelledby="publication-heading"><div class="card-body">
        <h2 class="h5" id="publication-heading">Gallery publication</h2>
        <?php if ($project['gallery_status'] === 'published'): ?>
            <p><span class="badge text-bg-primary">Published</span> since <?= esc(format_datetime($project['published_at'])) ?><?= $project['published_by_name'] !== null ? ' by ' . esc($project['published_by_name']) : '' ?>.</p>
            <?php if ($isSuperAdmin): ?>
                <form method="post" action="/admin/projects/view" data-confirm="Remove this project from the public gallery?">
                    <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $projectId ?>">
                    <button class="btn btn-outline-danger" name="action" value="unpublish">Remove from gallery</button>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <p><span class="badge text-bg-light">Private</span> Not shown in the public gallery.</p>
            <?php if ($blockers !== []): ?>
                <p class="mb-1">Before it can be published:</p>
                <ul><?php foreach ($blockers as $blocker): ?><li><?= esc($blocker) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if ($isSuperAdmin): ?>
                <form method="post" action="/admin/projects/view">
                    <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $projectId ?>">
                    <button class="btn btn-primary" name="action" value="publish"<?= $blockers !== [] ? ' disabled' : '' ?>>Publish to the gallery</button>
                </form>
            <?php else: ?>
                <p class="small text-body-secondary mb-0">Only the Super Administrator can publish projects.</p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($publicationHistory !== []): ?>
            <details class="mt-3"><summary class="small">Publication history</summary>
                <ul class="small mt-2 mb-0">
                <?php foreach ($publicationHistory as $entry): ?>
                    <?php $details = json_decode((string) $entry['details'], true) ?: []; ?>
                    <li><?= esc(format_datetime($entry['created_at'])) ?>: <?= $entry['action'] === 'project.published' ? 'published' : 'unpublished' ?>
                        <?= $entry['actor_name'] !== null ? 'by ' . esc($entry['actor_name']) : '' ?><?= isset($details['reason']) ? ' (' . esc((string) $details['reason']) . ')' : '' ?></li>
                <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
    </div></section>

    <section class="card mb-4" aria-labelledby="images-heading"><div class="card-body">
        <h2 class="h5" id="images-heading">Images</h2>
        <p class="small text-body-secondary">The image with the lowest order number is the cover. Every image needs a short description for people who cannot see it.</p>
        <?php if ($images === []): ?><p>No images yet.</p><?php endif; ?>
        <?php foreach ($images as $image): ?>
            <div class="d-flex gap-3 align-items-start border-top pt-3 mb-3">
                <img class="project-thumb rounded border" src="/media/gallery?id=<?= (int) $image['file_id'] ?>" alt="<?= esc($image['alt_text']) ?>">
                <div class="flex-grow-1">
                    <?php if ($canEdit): ?>
                        <form method="post" action="/admin/projects/view" class="row g-2">
                            <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $projectId ?>">
                            <input type="hidden" name="image_id" value="<?= (int) $image['id'] ?>">
                            <div class="col-12"><label class="form-label small mb-0" for="alt-<?= (int) $image['id'] ?>">Description</label>
                                <input class="form-control form-control-sm" id="alt-<?= (int) $image['id'] ?>" name="alt_text" maxlength="255" required value="<?= esc($image['alt_text']) ?>"></div>
                            <div class="col-8"><label class="form-label small mb-0" for="caption-<?= (int) $image['id'] ?>">Caption (optional)</label>
                                <input class="form-control form-control-sm" id="caption-<?= (int) $image['id'] ?>" name="caption" maxlength="255" value="<?= esc((string) $image['caption']) ?>"></div>
                            <div class="col-4"><label class="form-label small mb-0" for="order-<?= (int) $image['id'] ?>">Order</label>
                                <input class="form-control form-control-sm" type="number" min="0" max="999" id="order-<?= (int) $image['id'] ?>" name="sort_order" value="<?= (int) $image['sort_order'] ?>"></div>
                            <div class="col-12 d-flex gap-2">
                                <button class="btn btn-sm btn-outline-primary" name="action" value="update_image">Save</button>
                            </div>
                        </form>
                        <form method="post" action="/admin/projects/view" class="mt-1" data-confirm="Remove this image from the project?">
                            <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $projectId ?>">
                            <input type="hidden" name="image_id" value="<?= (int) $image['id'] ?>">
                            <button class="btn btn-sm btn-link text-danger p-0" name="action" value="remove_image">Remove image</button>
                        </form>
                    <?php else: ?>
                        <p class="mb-1"><?= esc($image['alt_text']) ?></p>
                        <?php if ($image['caption'] !== null): ?><p class="small text-body-secondary mb-0"><?= esc($image['caption']) ?></p><?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ($canEdit): ?>
            <form method="post" action="/admin/projects/view" enctype="multipart/form-data" class="border-top pt-3 row g-2">
                <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $projectId ?>">
                <h3 class="h6 col-12 mb-0">Add images</h3>
                <div class="col-md-6">
                    <label class="form-label small" for="images">Files (<?= esc(FileStorage::allowedList('gallery')) ?>, up to <?= esc(format_bytes(FileStorage::maxBytes('gallery'))) ?> each)</label>
                    <input class="form-control<?= invalid_class($errors, 'images') ?>" type="file" id="images" name="images[]" multiple accept="<?= esc(FileStorage::acceptAttribute('gallery')) ?>">
                    <?= field_error($errors, 'images') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label small" for="new_alt_text">Description</label>
                    <input class="form-control<?= invalid_class($errors, 'alt_text') ?>" id="new_alt_text" name="alt_text" maxlength="255" placeholder="e.g. Coffee bag packaging, front view" value="<?= ($failedAction ?? '') === 'add_images' ? old($values, 'alt_text') : '' ?>">
                    <?= field_error($errors, 'alt_text') ?>
                    <div class="form-text">Applied to every file you add now; you can change each one afterwards.</div>
                </div>
                <div class="col-12"><button class="btn btn-outline-primary" name="action" value="add_images">Upload</button></div>
            </form>
        <?php endif; ?>
    </div></section>
</div>

<div class="col-lg-5">
    <section class="card mb-4" aria-labelledby="consent-heading"><div class="card-body">
        <h2 class="h5" id="consent-heading">Client consent</h2>
        <?php if ($consent !== null): ?>
            <p class="mb-1"><span class="badge text-bg-success">Given</span> <?= esc(format_datetime($consent['granted_at'])) ?></p>
            <p class="small mb-1">
                <?= $consent['method'] === 'client_portal'
                    ? 'Agreed by ' . esc($consent['granted_by_name']) . ' in their account.'
                    : 'Recorded by ' . esc($consent['granted_by_name']) . ' (' . esc($channelLabels[$consent['channel']] ?? (string) $consent['channel']) . ').' ?>
                Company name <?= $consent['show_company_name'] ? '<strong>may</strong>' : '<strong>may not</strong>' ?> be shown.
            </p>
            <?php if ($consent['note'] !== null): ?><p class="small mb-1">Note: <?= esc($consent['note']) ?></p><?php endif; ?>
            <blockquote class="small border-start ps-2 text-body-secondary">“<?= esc($consent['wording_text']) ?>” (<?= esc($consent['wording_version']) ?>)</blockquote>
            <?php if ($isSuperAdmin): ?>
                <form method="post" action="/admin/projects/view" data-confirm="Withdraw consent? The project will be removed from the gallery immediately.">
                    <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $projectId ?>">
                    <label class="form-label small" for="withdraw_note">Reason (e.g. client asked by phone)</label>
                    <input class="form-control form-control-sm mb-2" id="withdraw_note" name="note" maxlength="500">
                    <button class="btn btn-sm btn-outline-danger" name="action" value="withdraw_consent">Withdraw consent</button>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <p>No active consent. The client can give it from their account (<em>My projects</em>)<?= $isSuperAdmin ? ', or you can record consent they gave you off-platform:' : '.' ?></p>
            <?php if ($isSuperAdmin): ?>
                <form method="post" action="/admin/projects/view" enctype="multipart/form-data" class="row g-2" novalidate>
                    <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $projectId ?>">
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="show_company_name" name="show_company_name" value="1"<?= ($values['show_company_name'] ?? '') === '1' ? ' checked' : '' ?>>
                            <label class="form-check-label" for="show_company_name">The client allows their company name to be shown</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <p class="small mb-1">Wording the client agreed to:</p>
                        <blockquote class="small border-start ps-2 text-body-secondary mb-0">“<?= esc(ConsentService::wording(false)) ?>”</blockquote>
                        <p class="small text-body-secondary">With the box above ticked, “<?= esc((string) Config::get('consent.without_company_name')) ?>” becomes “<?= esc((string) Config::get('consent.with_company_name')) ?>”.</p>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small" for="channel">How they agreed</label>
                        <select class="form-select form-select-sm<?= invalid_class($errors, 'channel') ?>" id="channel" name="channel">
                            <option value="">Choose…</option>
                            <?php foreach ($channelLabels as $key => $text): ?>
                                <option value="<?= esc($key) ?>"<?= ($values['channel'] ?? '') === $key ? ' selected' : '' ?>><?= esc($text) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'channel') ?>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small" for="note">Who agreed and when</label>
                        <input class="form-control form-control-sm<?= invalid_class($errors, 'note') ?>" id="note" name="note" maxlength="500" value="<?= ($failedAction ?? '') === 'record_consent' ? old($values, 'note') : '' ?>">
                        <?= field_error($errors, 'note') ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label small" for="evidence">Evidence, e.g. a screenshot of the message (optional)</label>
                        <input class="form-control form-control-sm" type="file" id="evidence" name="evidence" accept="<?= esc(FileStorage::acceptAttribute('staff')) ?>">
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input<?= invalid_class($errors, 'confirm') ?>" type="checkbox" id="confirm" name="confirm" value="1">
                            <label class="form-check-label small" for="confirm">I confirm the client agreed to this wording.</label>
                            <?= field_error($errors, 'confirm') ?>
                        </div>
                    </div>
                    <div class="col-12"><button class="btn btn-sm btn-primary" name="action" value="record_consent">Record consent</button></div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
        <?php $pastConsents = array_filter($consentHistory, static fn (array $row): bool => $row['withdrawn_at'] !== null); ?>
        <?php if ($pastConsents !== []): ?>
            <details class="mt-3"><summary class="small">Earlier consents (<?= count($pastConsents) ?>)</summary>
                <ul class="small mt-2 mb-0">
                <?php foreach ($pastConsents as $row): ?>
                    <li>Given <?= esc(format_datetime($row['granted_at'])) ?> (<?= $row['method'] === 'client_portal' ? 'client account' : 'recorded by ' . esc($row['granted_by_name']) ?>),
                        withdrawn <?= esc(format_datetime($row['withdrawn_at'])) ?><?= $row['withdrawn_by_name'] !== null ? ' by ' . esc($row['withdrawn_by_name']) : '' ?><?= $row['withdrawal_note'] !== null ? ': ' . esc($row['withdrawal_note']) : '' ?></li>
                <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
    </div></section>

    <section class="card" aria-labelledby="details-heading"><div class="card-body">
        <h2 class="h5" id="details-heading">Public details</h2>
        <p class="small"><?= $project['summary'] !== null ? esc($project['summary']) : '<em>No summary yet.</em>' ?></p>
        <?php if ($specifications !== []): ?>
            <dl class="row small mb-0">
                <?php foreach ($specifications as $specification): ?>
                    <dt class="col-5"><?= esc($specification['label']) ?></dt><dd class="col-7"><?= esc($specification['value']) ?></dd>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </div></section>
</div>
</div>
<?php View::end(); ?>

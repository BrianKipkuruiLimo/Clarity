<?php

declare(strict_types=1);

Auth::requirePermission('upload_files');

$projectId = is_post() ? post_id('id') : query_id('id');
$project = $projectId === null ? null : Project::find($projectId);
if ($projectId !== null && $project === null) {
    abort(404, 'That project could not be found.');
}
$errors = [];
$values = $project ?? [];
$specifications = $project === null ? [] : Project::specifications((int) $project['id']);

if (is_post()) {
    $values = $_POST;
    try {
        $savedId = ProjectService::save($projectId, $_POST, (int) Auth::id());
        flash('success', $project === null ? 'Project created. Now add its images.' : 'Project saved.');
        redirect('/admin/projects/view?id=' . $savedId);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
        $specifications = [];
        foreach ((array) ($_POST['spec_label'] ?? []) as $index => $label) {
            $specifications[] = ['label' => is_string($label) ? $label : '', 'value' => is_string($_POST['spec_value'][$index] ?? null) ? $_POST['spec_value'][$index] : ''];
        }
    }
}
// Fixed blank rows instead of a JavaScript "add row" button: works without scripts, and
// blank rows are ignored on save.
$specRows = array_slice(array_pad($specifications, max(count($specifications) + 3, 6), ['label' => '', 'value' => '']), 0, ProjectService::MAX_SPECIFICATIONS);
$companies = Company::clients();
$categories = GalleryCategory::all();

View::start($project === null ? 'Add project' : 'Edit project', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2"><?= $project === null ? 'Add a project' : 'Edit ' . esc($project['title']) ?></h1>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>
<form method="post" action="/admin/projects/edit" class="row g-3" novalidate>
    <?= CSRF::field() ?>
    <?php if ($project !== null): ?><input type="hidden" name="id" value="<?= (int) $project['id'] ?>"><?php endif; ?>
    <div class="col-md-8">
        <label class="form-label" for="title">Title</label>
        <input class="form-control<?= invalid_class($errors, 'title') ?>" id="title" name="title" maxlength="255" required value="<?= old($values, 'title') ?>">
        <?= field_error($errors, 'title') ?>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="completed_on">Completed on</label>
        <input class="form-control<?= invalid_class($errors, 'completed_on') ?>" type="date" id="completed_on" name="completed_on" value="<?= old($values, 'completed_on') ?>">
        <?= field_error($errors, 'completed_on') ?>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="company_id">Client</label>
        <select class="form-select<?= invalid_class($errors, 'company_id') ?>" id="company_id" name="company_id" required>
            <option value="">Choose…</option>
            <?php foreach ($companies as $company): ?>
                <option value="<?= (int) $company['id'] ?>"<?= (string) ($values['company_id'] ?? '') === (string) $company['id'] ? ' selected' : '' ?>>
                    <?= esc($company['name']) ?><?= $company['status'] === 'unverified' ? ' (unverified)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'company_id') ?>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="gallery_category_id">Gallery category</label>
        <select class="form-select<?= invalid_class($errors, 'gallery_category_id') ?>" id="gallery_category_id" name="gallery_category_id">
            <option value="">None</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= (int) $category['id'] ?>"<?= (string) ($values['gallery_category_id'] ?? '') === (string) $category['id'] ? ' selected' : '' ?>><?= esc($category['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'gallery_category_id') ?>
    </div>
    <div class="col-12">
        <label class="form-label" for="summary">Summary <span class="text-body-secondary small">(shown on gallery cards; required to publish)</span></label>
        <textarea class="form-control<?= invalid_class($errors, 'summary') ?>" id="summary" name="summary" rows="2" maxlength="500"><?= old($values, 'summary') ?></textarea>
        <?= field_error($errors, 'summary') ?>
    </div>
    <div class="col-12">
        <label class="form-label" for="case_study">Case study</label>
        <textarea class="form-control<?= invalid_class($errors, 'case_study') ?>" id="case_study" name="case_study" rows="8" maxlength="20000"><?= old($values, 'case_study') ?></textarea>
        <div class="form-text">Plain text. Leave a blank line between paragraphs. Do not include anything the client has not agreed to make public, such as prices.</div>
        <?= field_error($errors, 'case_study') ?>
    </div>
    <fieldset class="col-12">
        <legend class="h6">Specifications <span class="text-body-secondary small fw-normal">(e.g. Paper · 350gsm matte; blank rows are ignored)</span></legend>
        <?php if (isset($errors['specifications'])): ?><div class="text-danger small mb-2"><?= esc($errors['specifications']) ?></div><?php endif; ?>
        <?php foreach ($specRows as $index => $row): ?>
            <div class="row g-2 mb-2">
                <div class="col-5"><input class="form-control form-control-sm" name="spec_label[]" maxlength="100" aria-label="Specification <?= $index + 1 ?> label" value="<?= esc($row['label']) ?>"></div>
                <div class="col-7"><input class="form-control form-control-sm" name="spec_value[]" maxlength="255" aria-label="Specification <?= $index + 1 ?> value" value="<?= esc($row['value']) ?>"></div>
            </div>
        <?php endforeach; ?>
    </fieldset>
    <div class="col-12 d-flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $project === null ? 'Create project' : 'Save changes' ?></button>
        <a class="btn btn-outline-secondary" href="<?= $project === null ? '/admin/projects' : '/admin/projects/view?id=' . (int) $project['id'] ?>">Cancel</a>
    </div>
</form>
<?php View::end(); ?>

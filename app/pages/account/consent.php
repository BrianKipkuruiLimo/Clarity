<?php

declare(strict_types=1);

Auth::requireClient();

$companyId = (int) Auth::companyId();
$projectId = is_post() ? post_id('project') : query_id('project');
$project = $projectId === null ? null : Project::find($projectId);
// Same response whether the project does not exist or belongs to another company.
if ($project === null || (int) $project['company_id'] !== $companyId) {
    abort(404, 'That project could not be found.');
}
$projectId = (int) $project['id'];
$errors = [];

if (is_post()) {
    try {
        if (post_string('action') === 'withdraw') {
            ConsentService::withdraw($projectId, $companyId, $_POST['note'] ?? null, (int) Auth::id());
            flash('success', 'Permission withdrawn. The project has been removed from the public gallery.');
        } else {
            ConsentService::grantByClient($projectId, $companyId, ($_POST['show_company_name'] ?? '') === '1', ($_POST['agree'] ?? '') === '1', (int) Auth::id());
            flash('success', 'Thank you. Your permission is recorded; the studio will decide whether to publish the project.');
        }
        redirect('/account/consent?project=' . $projectId);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
    }
}

$consent = Project::activeConsent($projectId);
$images = Project::images($projectId);

View::start('Gallery permission', ['area' => 'account']);
View::partial('account-nav');
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="/account/projects">My projects</a></li>
    <li class="breadcrumb-item active" aria-current="page"><?= esc($project['title']) ?></li>
</ol></nav>
<h1 class="h2"><?= esc($project['title']) ?></h1>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>

<div class="row g-4">
    <div class="col-lg-6">
        <h2 class="h5">What would be shown</h2>
        <p><?= $project['summary'] !== null ? esc($project['summary']) : '<em>The studio has not written a public summary yet.</em>' ?></p>
        <?php if ($images === []): ?>
            <p class="text-body-secondary small">No images selected yet.</p>
        <?php else: ?>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($images as $image): ?>
                    <img class="project-thumb rounded border" src="/media/gallery?id=<?= (int) $image['file_id'] ?>" alt="<?= esc($image['alt_text']) ?>">
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($project['gallery_status'] === 'published'): ?>
            <p class="mt-3"><a href="/project?slug=<?= esc(rawurlencode($project['slug'])) ?>">See it in the gallery</a></p>
        <?php endif; ?>
    </div>
    <div class="col-lg-6">
        <div class="card"><div class="card-body">
        <?php if ($consent !== null): ?>
            <h2 class="h5">Your permission</h2>
            <p class="mb-1">Given on <?= esc(format_datetime($consent['granted_at'])) ?><?= $consent['method'] === 'staff_recorded' ? ' (recorded by the studio from your conversation with them)' : '' ?>.</p>
            <blockquote class="border-start ps-2 text-body-secondary small">“<?= esc($consent['wording_text']) ?>”</blockquote>
            <form method="post" action="/account/consent" data-confirm="Withdraw permission? The project will be removed from the public gallery straight away.">
                <?= CSRF::field() ?><input type="hidden" name="project" value="<?= $projectId ?>">
                <label class="form-label small" for="note">Anything you want the studio to know (optional)</label>
                <input class="form-control form-control-sm mb-2" id="note" name="note" maxlength="500">
                <button class="btn btn-outline-danger" name="action" value="withdraw">Withdraw permission</button>
            </form>
        <?php else: ?>
            <h2 class="h5">Give permission</h2>
            <form method="post" action="/account/consent" novalidate>
                <?= CSRF::field() ?><input type="hidden" name="project" value="<?= $projectId ?>">
                <fieldset class="mb-3">
                    <legend class="form-label">Show our company name?</legend>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="show_company_name" id="name_no" value="0" checked>
                        <label class="form-check-label" for="name_no">No, show the work without our name</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="show_company_name" id="name_yes" value="1">
                        <label class="form-check-label" for="name_yes">Yes, our company name may be shown</label>
                    </div>
                </fieldset>
                <p class="small mb-1">By ticking the box you agree to:</p>
                <blockquote class="border-start ps-2 text-body-secondary small">“<?= esc(ConsentService::wording(false)) ?>” <br>(or “<?= esc((string) Config::get('consent.with_company_name')) ?>” if you chose Yes above)</blockquote>
                <div class="form-check mb-3">
                    <input class="form-check-input<?= invalid_class($errors, 'agree') ?>" type="checkbox" id="agree" name="agree" value="1">
                    <label class="form-check-label" for="agree">I agree, on behalf of my company</label>
                    <?= field_error($errors, 'agree') ?>
                </div>
                <button class="btn btn-primary">Give permission</button>
            </form>
        <?php endif; ?>
        </div></div>
    </div>
</div>
<?php View::end(); ?>

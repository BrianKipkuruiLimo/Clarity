<?php

declare(strict_types=1);

Auth::requireSuperAdmin();

$type = (is_post() ? post_string('type') : query_string('type')) === 'designer' ? 'designer' : 'client';
$errors = [];
$values = [];

if (is_post()) {
    $values = array_map(static fn ($value) => is_string($value) ? trim($value) : '', $_POST);
    try {
        $userId = $type === 'designer'
            ? AccountService::createDesigner($values, (int) Auth::id())
            : AccountService::createClient($values, (int) Auth::id());
        flash('success', 'Account created. Issue an access code so they can set their password.');
        redirect('/admin/access-codes?user=' . $userId);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
    }
}

View::start($type === 'designer' ? 'Add designer' : 'Add client', ['area' => 'admin']);
View::partial('admin-nav');
?>
<div class="container-narrow px-0">
    <h1 class="h2"><?= $type === 'designer' ? 'Add a designer' : 'Add a client' ?></h1>
    <p class="text-body-secondary">
        <?= $type === 'designer'
            ? 'The designer can view all projects and orders. Choose what else they may do on the Designer permissions page.'
            : 'This creates the client company and its single login. A mobile number lets the access code be sent by SMS.' ?>
    </p>
    <?php if (isset($errors[''])): ?><div class="alert alert-danger"><?= esc($errors['']) ?></div><?php endif; ?>
    <form method="post" action="/admin/accounts/new" novalidate>
        <?= CSRF::field() ?>
        <input type="hidden" name="type" value="<?= esc($type) ?>">
        <?php if ($type === 'client'): ?>
            <div class="mb-3">
                <label class="form-label" for="company_name">Company or client name</label>
                <input class="form-control<?= invalid_class($errors, 'company_name') ?>" id="company_name" name="company_name" maxlength="150" value="<?= old($values, 'company_name') ?>" required>
                <?= field_error($errors, 'company_name') ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="contact_name">Contact person</label>
                <input class="form-control<?= invalid_class($errors, 'contact_name') ?>" id="contact_name" name="contact_name" maxlength="150" value="<?= old($values, 'contact_name') ?>" required>
                <?= field_error($errors, 'contact_name') ?>
            </div>
        <?php else: ?>
            <div class="mb-3">
                <label class="form-label" for="name">Name</label>
                <input class="form-control<?= invalid_class($errors, 'name') ?>" id="name" name="name" maxlength="150" value="<?= old($values, 'name') ?>" required>
                <?= field_error($errors, 'name') ?>
            </div>
        <?php endif; ?>
        <div class="mb-3">
            <label class="form-label" for="email">Email</label>
            <input class="form-control<?= invalid_class($errors, 'email') ?>" id="email" name="email" type="email" maxlength="255" value="<?= old($values, 'email') ?>">
            <?= field_error($errors, 'email') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="phone">Mobile number</label>
            <input class="form-control<?= invalid_class($errors, 'phone') ?>" id="phone" name="phone" type="tel" maxlength="32" value="<?= old($values, 'phone') ?>" aria-describedby="phone-help">
            <div id="phone-help" class="form-text">Kenyan numbers like 0712 345 678 are fine; other countries start with +.</div>
            <?= field_error($errors, 'phone') ?>
        </div>
        <?php if ($type === 'client'): ?>
            <div class="mb-3">
                <label class="form-label" for="address">Address (optional)</label>
                <textarea class="form-control<?= invalid_class($errors, 'address') ?>" id="address" name="address" rows="2" maxlength="500"><?= old($values, 'address') ?></textarea>
                <?= field_error($errors, 'address') ?>
            </div>
        <?php endif; ?>
        <button class="btn btn-primary" type="submit">Create account</button>
        <a class="btn btn-link" href="/admin/accounts?type=<?= esc($type) ?>">Cancel</a>
    </form>
</div>
<?php View::end(); ?>

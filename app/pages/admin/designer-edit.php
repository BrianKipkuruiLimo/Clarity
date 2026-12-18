<?php

declare(strict_types=1);

Auth::requireSuperAdmin();

$userId = is_post() ? post_id('user_id') : query_id('id');
$designer = $userId === null ? null : User::find($userId);
if ($designer === null || $designer['role'] !== 'designer') {
    abort(404, 'That designer could not be found.');
}
$errors = [];

if (is_post()) {
    try {
        AccountService::updateDesigner((int) $designer['id'], $_POST, (int) Auth::id());
        flash('success', 'Designer details saved.');
        redirect('/admin/accounts?type=designer');
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
    }
}
$values = is_post() ? $_POST : $designer;

View::start('Edit ' . $designer['name'], ['area' => 'admin']);
View::partial('admin-nav');
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small"><li class="breadcrumb-item"><a href="/admin/accounts?type=designer">Designers</a></li><li class="breadcrumb-item active" aria-current="page"><?= esc($designer['name']) ?></li></ol></nav>
<h1 class="h2">Edit designer</h1>
<p class="text-body-secondary">The email and phone are what they sign in with. Permissions are set on the <a href="/admin/permissions">Designer permissions</a> page.</p>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>
<form method="post" action="/admin/designers/edit" class="card" style="max-width:40rem" novalidate><div class="card-body">
    <?= CSRF::field() ?><input type="hidden" name="user_id" value="<?= (int) $designer['id'] ?>">
    <?php foreach (['name' => ['Name', 150], 'email' => ['Email', 254], 'phone' => ['Phone', 30]] as $field => [$text, $max]): ?>
        <div class="mb-3">
            <label class="form-label" for="<?= $field ?>"><?= esc($text) ?></label>
            <input class="form-control<?= invalid_class($errors, $field) ?>" id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $max ?>" value="<?= old($values, $field) ?>"<?= $field === 'email' ? ' type="email"' : '' ?>>
            <?= field_error($errors, $field) ?>
        </div>
    <?php endforeach; ?>
    <button class="btn btn-primary">Save</button>
    <a class="btn btn-link" href="/admin/accounts?type=designer">Cancel</a>
</div></form>
<?php View::end(); ?>

<?php

declare(strict_types=1);

// Correcting a client's details changes what they sign in with, so it is Super Administrator only (D-036).
Auth::requireSuperAdmin();

$companyId = is_post() ? post_id('company_id') : query_id('id');
$company = $companyId === null ? null : Company::find($companyId);
if ($company === null || (bool) $company['is_studio'] || $company['status'] === 'archived') {
    abort(404, 'That client could not be found.');
}
$account = Database::fetchOne("SELECT id, name, email, phone FROM users WHERE company_id = :id AND role = 'client'", ['id' => (int) $company['id']]);
$errors = [];

if (is_post()) {
    try {
        AccountService::updateClient((int) $company['id'], $_POST, (int) Auth::id());
        flash('success', 'Client details saved.');
        redirect('/admin/clients/view?id=' . (int) $company['id']);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
    }
}

$values = is_post() ? $_POST : [
    'company_name' => $company['name'], 'contact_name' => $company['contact_name'] ?? ($account['name'] ?? ''),
    'email' => $account['email'] ?? $company['email'], 'phone' => $account['phone'] ?? $company['phone'], 'address' => $company['address'],
];

View::start('Edit ' . $company['name'], ['area' => 'admin']);
View::partial('admin-nav');
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small"><li class="breadcrumb-item"><a href="/admin/clients/view?id=<?= (int) $company['id'] ?>"><?= esc($company['name']) ?></a></li><li class="breadcrumb-item active" aria-current="page">Edit details</li></ol></nav>
<h1 class="h2">Edit client details</h1>
<p class="text-body-secondary">The email and phone below are also what the client signs in with. Tell them if you change it.</p>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>
<form method="post" action="/admin/clients/edit" class="card" style="max-width:40rem" novalidate><div class="card-body">
    <?= CSRF::field() ?><input type="hidden" name="company_id" value="<?= (int) $company['id'] ?>">
    <?php foreach (['company_name' => ['Company or client name', 150], 'contact_name' => ['Contact person', 150], 'email' => ['Email', 254], 'phone' => ['Phone', 30]] as $field => [$text, $max]): ?>
        <div class="mb-3">
            <label class="form-label" for="<?= $field ?>"><?= esc($text) ?></label>
            <input class="form-control<?= invalid_class($errors, $field) ?>" id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $max ?>" value="<?= old($values, $field) ?>"<?= $field === 'email' ? ' type="email"' : '' ?>>
            <?= field_error($errors, $field) ?>
        </div>
    <?php endforeach; ?>
    <div class="mb-3">
        <label class="form-label" for="address">Address (optional)</label>
        <textarea class="form-control<?= invalid_class($errors, 'address') ?>" id="address" name="address" rows="2" maxlength="500"><?= old($values, 'address') ?></textarea>
        <?= field_error($errors, 'address') ?>
    </div>
    <button class="btn btn-primary">Save</button>
    <a class="btn btn-link" href="/admin/clients/view?id=<?= (int) $company['id'] ?>">Cancel</a>
</div></form>
<?php View::end(); ?>

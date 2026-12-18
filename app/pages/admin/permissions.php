<?php

declare(strict_types=1);

Auth::requireSuperAdmin();

if (is_post()) {
    $designerId = post_id('designer_id');
    $selected = isset($_POST['permissions']) && is_array($_POST['permissions']) ? $_POST['permissions'] : [];
    try {
        if ($designerId === null) {
            throw ValidationException::single('', 'Choose a designer.');
        }
        $changes = AccountService::setPermissions($designerId, $selected, (int) Auth::id());
        $changed = count($changes['granted']) + count($changes['revoked']);
        flash('success', $changed === 0 ? 'No changes to save.' : 'Permissions updated (' . $changed . ' change' . ($changed === 1 ? '' : 's') . ').');
    } catch (ValidationException $exception) {
        flash('danger', $exception->getMessage());
    }
    redirect('/admin/permissions');
}

$designers = array_values(array_filter(User::listByRole('designer'), static fn (array $d): bool => $d['status'] !== 'disabled'));
$grants = [];
foreach (Database::fetchAll(
    "SELECT p.user_id, p.permission FROM user_permissions p JOIN users u ON u.id = p.user_id WHERE u.role = 'designer'"
) as $row) {
    $grants[(int) $row['user_id']][$row['permission']] = true;
}

View::start('Designer permissions', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2">Designer permissions</h1>
<p class="text-body-secondary">
    Every designer can view all projects and orders. Tick what each designer may also change.
    Managing accounts, access codes, permissions and gallery publication always stays with the Super Administrator.
</p>

<?php if ($designers === []): ?>
    <p>There are no active designer accounts. <a href="/admin/accounts/new?type=designer">Add a designer</a>.</p>
<?php endif; ?>

<?php foreach ($designers as $designer): ?>
    <form method="post" action="/admin/permissions" class="card mb-3">
        <?= CSRF::field() ?>
        <input type="hidden" name="designer_id" value="<?= (int) $designer['id'] ?>">
        <div class="card-body">
            <h2 class="h5 mb-3"><?= esc($designer['name']) ?>
                <?php if ($designer['status'] === 'pending'): ?><span class="badge text-bg-warning">Pending</span><?php endif; ?>
            </h2>
            <div class="row row-cols-1 row-cols-md-2 g-2 mb-3">
                <?php foreach (Permissions::LABELS as $permission => $description): ?>
                    <?php $fieldId = 'perm-' . (int) $designer['id'] . '-' . $permission; ?>
                    <div class="col">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="permissions[]" value="<?= esc($permission) ?>" id="<?= esc($fieldId) ?>"
                                <?= isset($grants[(int) $designer['id']][$permission]) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="<?= esc($fieldId) ?>"><?= esc($description) ?></label>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <button class="btn btn-primary btn-sm" type="submit">Save permissions for <?= esc($designer['name']) ?></button>
        </div>
    </form>
<?php endforeach; ?>
<?php View::end(); ?>

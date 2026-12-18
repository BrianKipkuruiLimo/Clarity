<?php

declare(strict_types=1);

Auth::requireSuperAdmin();

$type = query_string('type') === 'designer' ? 'designer' : 'client';

if (is_post()) {
    $userId = post_id('user_id');
    $action = post_string('action');
    $returnType = post_string('type') === 'designer' ? 'designer' : 'client';
    try {
        if ($userId === null || !in_array($action, ['disable', 'enable'], true)) {
            throw ValidationException::single('', 'Choose a valid account and action.');
        }
        if ($action === 'disable') {
            AccountService::disable($userId, (int) Auth::id());
            flash('success', 'Account disabled. It has been signed out everywhere and any open access code was cancelled.');
        } else {
            AccountService::enable($userId, (int) Auth::id());
            flash('success', 'Account enabled.');
        }
    } catch (ValidationException $exception) {
        flash('danger', $exception->getMessage());
    }
    redirect('/admin/accounts?type=' . $returnType);
}

$accounts = User::listByRole($type);

View::start($type === 'designer' ? 'Designer accounts' : 'Client accounts', ['area' => 'admin']);
View::partial('admin-nav');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h2 mb-0">Accounts</h1>
    <a class="btn btn-primary" href="/admin/accounts/new?type=<?= esc($type) ?>">Add <?= $type === 'designer' ? 'designer' : 'client' ?></a>
</div>
<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link<?= $type === 'client' ? ' active' : '' ?>" href="/admin/accounts?type=client">Clients</a></li>
    <li class="nav-item"><a class="nav-link<?= $type === 'designer' ? ' active' : '' ?>" href="/admin/accounts?type=designer">Designers</a></li>
</ul>
<p class="text-body-secondary small">
    New accounts start as <em>pending</em>. Issue an access code so the person can set their password.
    <?php if ($type === 'client'): ?>Each client company has exactly one account.<?php endif; ?>
</p>

<div class="table-responsive">
    <table class="table align-middle">
        <thead>
        <tr>
            <th scope="col"><?= $type === 'client' ? 'Company / contact' : 'Name' ?></th>
            <th scope="col">Email</th>
            <th scope="col">Phone</th>
            <th scope="col">Status</th>
            <th scope="col">Last sign-in</th>
            <th scope="col"><span class="visually-hidden">Actions</span></th>
        </tr>
        </thead>
        <tbody>
        <?php if ($accounts === []): ?>
            <tr><td colspan="6" class="text-center text-body-secondary py-4">No <?= $type ?> accounts yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($accounts as $account): ?>
            <tr>
                <td>
                    <?php if ($type === 'client'): ?>
                        <strong><a href="/admin/clients/view?id=<?= (int) $account['company_id'] ?>"><?= esc($account['company_name']) ?></a></strong>
                        <?php if ($account['company_status'] === 'unverified'): ?><span class="badge text-bg-warning">Unverified enquiry</span><?php endif; ?>
                        <br><span class="text-body-secondary"><?= esc($account['name']) ?></span>
                    <?php else: ?>
                        <?= esc($account['name']) ?> <a class="small" href="/admin/designers/edit?id=<?= (int) $account['id'] ?>">Edit</a>
                    <?php endif; ?>
                </td>
                <td><?= esc((string) ($account['email'] ?? '—')) ?></td>
                <td><?= esc((string) ($account['phone'] ?? '—')) ?></td>
                <td><span class="badge text-bg-<?= User::statusBadge($account['status']) ?>"><?= esc(label($account['status'])) ?></span></td>
                <td><?= esc(format_datetime($account['last_login_at'])) ?></td>
                <td class="text-end text-nowrap">
                    <?php if ($account['status'] !== 'disabled'): ?>
                        <a class="btn btn-sm btn-outline-primary" href="/admin/access-codes?user=<?= (int) $account['id'] ?>">Access code</a>
                    <?php endif; ?>
                    <form method="post" action="/admin/accounts" class="d-inline"
                          data-confirm="<?= $account['status'] === 'disabled' ? 'Enable this account?' : 'Disable this account? It will be signed out immediately.' ?>">
                        <?= CSRF::field() ?>
                        <input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>">
                        <input type="hidden" name="type" value="<?= esc($type) ?>">
                        <?php if ($account['status'] === 'disabled'): ?>
                            <button class="btn btn-sm btn-outline-success" name="action" value="enable">Enable</button>
                        <?php else: ?>
                            <button class="btn btn-sm btn-outline-danger" name="action" value="disable">Disable</button>
                        <?php endif; ?>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php View::end(); ?>

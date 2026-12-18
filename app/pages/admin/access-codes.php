<?php

declare(strict_types=1);

Auth::requireSuperAdmin();

if (is_post()) {
    $userId = post_id('user_id');
    $action = post_string('action');
    try {
        if ($userId === null) {
            throw ValidationException::single('', 'Choose an account.');
        }
        if ($action === 'issue') {
            $reason = Validators::optionalText($_POST['reason'] ?? null, 255);
            if ($reason === false) {
                throw ValidationException::single('', 'The reason can be up to 255 characters.');
            }
            $issued = AccessCodeService::issue($userId, $reason, isset($_POST['send_sms']), (int) Auth::id());
            // Kept in the session only until the next page view shows it once (post/redirect/get,
            // so refreshing the page never issues a second code).
            $_SESSION['_issued_code'] = ['user_id' => $userId] + $issued;
        } elseif ($action === 'revoke') {
            if (AccessCodeService::revokeOpenCodes($userId) > 0) {
                AuditLog::record('access_code.revoked', 'user', $userId);
                flash('success', 'The open access code was cancelled.');
            }
        } else {
            throw ValidationException::single('', 'Choose a valid action.');
        }
    } catch (ValidationException $exception) {
        flash('danger', $exception->getMessage());
    }
    redirect('/admin/access-codes?user=' . (int) $userId);
}

header('Cache-Control: no-store');
$userId = query_id('user');
$user = $userId === null ? null : User::find($userId);
$issued = null;
if ($user !== null && (int) ($_SESSION['_issued_code']['user_id'] ?? 0) === (int) $user['id']) {
    $issued = $_SESSION['_issued_code'];
}
unset($_SESSION['_issued_code']);
$history = AccessCodeService::history($user === null ? null : (int) $user['id']);
$hasOpenCode = $user !== null && in_array('open', array_column($history, 'state'), true);
$smsReady = SmsService::isConfigured();

View::start('Access codes', ['area' => 'admin']);
View::partial('admin-nav');
?>
<h1 class="h2">Access codes</h1>
<p class="text-body-secondary">A code lets a client or designer set their password, either for the first time or after forgetting it. Codes work once, expire after 24 hours and stop working after 5 wrong attempts. Check who you are talking to before you issue one.</p>

<?php if ($issued !== null): ?>
    <div class="alert alert-success" role="status">
        <h2 class="h5">Code for <?= esc($user['name']) ?></h2>
        <p class="display-5 font-monospace mb-2" aria-label="Access code"><?= esc(implode(' ', str_split($issued['code'], 3))) ?></p>
        <p class="mb-1">Purpose: <?= $issued['purpose'] === 'onboarding' ? 'first sign-in' : 'password recovery' ?>. Expires <?= esc(format_datetime($issued['expires_at'])) ?>.</p>
        <p class="mb-1">
            <?php if ($issued['sms_status'] === 'sent'): ?>Sent by SMS to <?= esc((string) $user['phone']) ?>.
            <?php elseif ($issued['sms_status'] === 'failed'): ?><strong>The SMS could not be sent.</strong> Give the code to them another way.
            <?php else: ?>Not sent by SMS. Give it to them by WhatsApp, phone or in person.<?php endif; ?>
        </p>
        <p class="mb-0 small">They enter it at <strong><?= esc((string) Config::get('app.url')) ?>/account/access-code</strong>. This code will not be shown again.</p>
    </div>
<?php endif; ?>

<?php if ($user === null): ?>
    <p>To issue a code, open <a href="/admin/accounts">Accounts</a> and choose <em>Access code</em> next to the person.</p>
<?php elseif ($user['role'] === 'super_admin'): ?>
    <div class="alert alert-info">The Super Administrator recovers their account on the server with <code>php bin/create-super-admin.php --reset</code>.</div>
<?php else: ?>
    <div class="card mb-4"><div class="card-body">
        <h2 class="h5"><?= esc($user['name']) ?> <span class="badge text-bg-<?= User::statusBadge($user['status']) ?>"><?= esc(label($user['status'])) ?></span></h2>
        <p class="mb-3 text-body-secondary"><?= esc(User::roleLabel($user['role'])) ?> · <?= esc((string) ($user['email'] ?? 'no email')) ?> · <?= esc((string) ($user['phone'] ?? 'no phone')) ?></p>
        <?php if ($user['status'] === 'disabled' || $user['status'] === 'locked'): ?>
            <p class="mb-0">This account is disabled. Enable it on the Accounts page before issuing a code.</p>
        <?php else: ?>
            <form method="post" action="/admin/access-codes" class="row g-2 align-items-end">
                <?= CSRF::field() ?>
                <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                <div class="col-md-6">
                    <label class="form-label" for="reason">Reason (optional, kept in the log)</label>
                    <input class="form-control" id="reason" name="reason" maxlength="255"
                           placeholder="<?= $user['status'] === 'pending' ? 'e.g. New client onboarding' : 'e.g. Forgot password, confirmed by phone call' ?>">
                </div>
                <div class="col-md-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="send_sms" name="send_sms" value="1"
                            <?= $smsReady && $user['phone'] !== null ? 'checked' : 'disabled' ?>>
                        <label class="form-check-label" for="send_sms">Also send by SMS</label>
                    </div>
                    <?php if (!$smsReady): ?><div class="form-text">SMS is not configured.</div>
                    <?php elseif ($user['phone'] === null): ?><div class="form-text">No phone number on this account.</div><?php endif; ?>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-primary w-100" name="action" value="issue"><?= $hasOpenCode ? 'Issue a new code' : 'Issue code' ?></button>
                </div>
            </form>
            <?php if ($hasOpenCode): ?>
                <form method="post" action="/admin/access-codes" class="mt-2" data-confirm="Cancel the open code?">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                    <p class="small mb-1">An earlier code is still open. Issuing a new one cancels it.</p>
                    <button class="btn btn-sm btn-outline-danger" name="action" value="revoke">Cancel the open code</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div></div>
<?php endif; ?>

<h2 class="h5"><?= $user === null ? 'Recently issued codes' : 'Codes issued to this account' ?></h2>
<div class="table-responsive">
    <table class="table table-sm align-middle">
        <thead><tr>
            <?php if ($user === null): ?><th scope="col">Account</th><?php endif; ?>
            <th scope="col">Issued</th><th scope="col">By</th><th scope="col">Purpose</th><th scope="col">Reason</th>
            <th scope="col">SMS</th><th scope="col">State</th>
        </tr></thead>
        <tbody>
        <?php if ($history === []): ?>
            <tr><td colspan="7" class="text-center text-body-secondary py-3">No codes issued yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($history as $row): ?>
            <tr>
                <?php if ($user === null): ?><td><a href="/admin/access-codes?user=<?= (int) $row['user_id'] ?>"><?= esc($row['user_name']) ?></a></td><?php endif; ?>
                <td><?= esc(format_datetime($row['created_at'])) ?></td>
                <td><?= esc((string) ($row['issued_by_name'] ?? 'Server')) ?></td>
                <td><?= $row['purpose'] === 'onboarding' ? 'First sign-in' : 'Recovery' ?></td>
                <td><?= esc((string) ($row['issue_reason'] ?? '')) ?></td>
                <td><?= esc(label($row['sms_status'])) ?></td>
                <td><?= esc(label($row['state'])) ?><?= $row['state'] === 'used' ? ' ' . esc(format_datetime($row['consumed_at'])) : '' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php View::end(); ?>

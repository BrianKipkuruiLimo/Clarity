<?php

declare(strict_types=1);

Auth::requireStaff();

$orderId = is_post() ? post_id('id') : query_id('id');
$order = $orderId === null ? null : Order::find($orderId);
if ($order === null) {
    abort(404, 'That order could not be found.');
}
$orderId = (int) $order['id'];
$canManageOrder = Auth::can('manage_orders');
$canManageQuotes = Auth::can('manage_quotations');
$isSuperAdmin = Auth::isSuperAdmin();
$errors = [];
$failedAction = null;

if (is_post()) {
    $action = post_string('action');
    // Every action checks its permission here, on the server (D-036); hidden buttons are not access control.
    $permission = match ($action) {
        'change_status', 'add_note', 'assign' => 'manage_orders',
        'create_revision', 'send_draft', 'record_decision' => 'manage_quotations',
        'record_payment', 'void_payment' => 'manage_payments',
        'upload_file' => 'upload_files',
        'record_print_spec' => 'manage_orders',
        'delete_file' => 'super_admin',
        default => null,
    };
    if ($permission === null) {
        abort(400, 'Unknown action.');
    }
    if ($permission === 'super_admin' ? !$isSuperAdmin : !Auth::can($permission)) {
        abort(403, 'You do not have permission to do that.');
    }
    $actorId = (int) Auth::id();
    try {
        switch ($action) {
            case 'change_status':
                OrderLifecycle::changeStatus($orderId, post_string('from_status'), post_string('to_status'), $_POST['status_note'] ?? null, $actorId, $isSuperAdmin);
                flash('success', 'Stage updated.');
                break;
            case 'add_note':
                OrderLifecycle::addNote($orderId, $_POST, $actorId);
                flash('success', 'Note recorded.');
                break;
            case 'assign':
                OrderLifecycle::assignDesigner($orderId, $_POST['assigned_designer_id'] ?? null, $actorId);
                flash('success', 'Assigned designer updated.');
                break;
            case 'create_revision':
                $send = post_string('submit_mode') === 'send';
                QuotationService::createRevision($orderId, $_POST, $send, $actorId);
                flash('success', $send ? 'Quotation sent. Tell the client it is ready to review in their account.' : 'Draft saved. It has not been sent.');
                break;
            case 'send_draft':
                QuotationService::sendLatestDraft($orderId, $actorId);
                flash('success', 'Quotation sent. Tell the client it is ready to review in their account.');
                break;
            case 'record_payment':
                $paymentId = PaymentService::record($orderId, $_POST, $_FILES['proof'] ?? null, $actorId);
                flash('success', 'Payment recorded as receipt ' . Payment::receiptNumber(['id' => $paymentId, 'created_at' => gmdate('Y')]) . '.');
                break;
            case 'void_payment':
                PaymentService::void((int) post_id('payment_id'), $orderId, $_POST['void_reason'] ?? null, $actorId);
                flash('success', 'Payment voided. It stays in the history but no longer counts towards the balance.');
                break;
            case 'upload_file':
                ClientFileService::upload((int) $order['company_id'], $orderId, $_POST, $_FILES['file'] ?? null, $actorId);
                flash('success', 'File uploaded.' . (($_POST['client_visible'] ?? '') === '1' ? ' The client can see it in their account.' : ''));
                break;
            case 'delete_file':
                ClientFileService::softDelete((int) post_id('file_id'), (int) $order['company_id'], $_POST['delete_reason'] ?? null, $actorId);
                flash('success', 'File removed from the record. The stored copy is kept.');
                break;
            case 'record_print_spec':
                PrintSpecService::record($orderId, $_POST, $actorId);
                flash('success', 'Print specification recorded.');
                break;
            case 'record_decision':
                QuotationService::decide($orderId, (int) post_id('revision_id'), post_string('decision'), [
                    'method' => 'staff_recorded', 'channel' => $_POST['decision_channel'] ?? null,
                    'note' => $_POST['decision_note'] ?? null, 'upload' => $_FILES['decision_evidence'] ?? null,
                ], $actorId);
                flash('success', post_string('decision') === 'accepted' ? 'Acceptance recorded. The agreed price is set.' : 'Rejection recorded.');
                break;
        }
        redirect('/admin/orders/view?id=' . $orderId);
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
        $failedAction = $action;
    } catch (UploadException $exception) {
        $errors = ['' => $exception->getMessage()];
        $failedAction = $action;
    }
    $order = Order::find($orderId);
}

$items = Order::items($orderId);
$history = Order::statusHistory($orderId);
$fileGroups = ClientFileService::groupVersions(ClientFileService::orderFiles($orderId, false));
$printSpecs = PrintSpecService::forOrder($orderId);
$canUpload = Auth::can('upload_files');
$notes = OrderLifecycle::notes($orderId);
$matches = Order::possibleExistingClients($order);
$quotation = QuotationService::forOrder($orderId);
$revisions = $quotation === null ? [] : QuotationService::revisions((int) $quotation['id']);
$decisions = $quotation === null ? [] : QuotationService::decisions((int) $quotation['id']);
$latestSent = $quotation === null ? null : QuotationService::latestSent((int) $quotation['id']);
$latestDraft = ($revisions !== [] && $revisions[0]['sent_at'] === null) ? $revisions[0] : null;
$needsQuotation = $order['agreed_source'] !== 'catalog_fixed';
$payments = Payment::forOrder($orderId);
$paymentSummary = Payment::summary($orderId);
$canManagePayments = Auth::can('manage_payments');
$canRevise = $needsQuotation && ($quotation === null || $quotation['status'] !== 'accepted');
$designers = array_filter(array_merge(User::listByRole('super_admin'), User::listByRole('designer')), static fn (array $user): bool => $user['status'] === 'active');
$values = is_post() ? $_POST : [];
$channelLabels = ['whatsapp' => 'WhatsApp', 'phone' => 'Phone call', 'email' => 'Email', 'in_person' => 'In person', 'other' => 'Other'];
$noteTypes = ['instruction' => 'Instruction', 'agreement' => 'Agreement', 'decision' => 'Decision', 'general' => 'General note'];
$quoteBadge = ['draft' => 'secondary', 'sent' => 'info', 'accepted' => 'success', 'rejected' => 'danger', 'expired' => 'warning'];
$lineRows = array_fill(0, 5, ['description' => '', 'quantity' => '', 'unit_price' => '']);
if ($failedAction === 'create_revision') {
    foreach ((array) ($values['line_description'] ?? []) as $index => $description) {
        $lineRows[$index] = ['description' => (string) $description, 'quantity' => (string) ($values['line_quantity'][$index] ?? ''), 'unit_price' => (string) ($values['line_unit_price'][$index] ?? '')];
    }
} elseif ($revisions !== [] && $revisions[0]['line_items'] !== []) {
    // Start the next revision from the previous one, since most revisions change a line or two.
    foreach ($revisions[0]['line_items'] as $index => $line) {
        $lineRows[$index] = ['description' => $line['description'], 'quantity' => (string) $line['quantity'], 'unit_price' => $line['unit_price']];
    }
} elseif ($revisions === [] && $items !== []) {
    $lineRows[0] = ['description' => $items[0]['item_name'], 'quantity' => (string) $items[0]['quantity'], 'unit_price' => ''];
}
$formValue = static fn (string $field, string $default = ''): string
    => esc($failedAction === 'create_revision' ? (string) ($values[$field] ?? '') : $default);

View::start(Order::reference($orderId), ['area' => 'admin']);
View::partial('admin-nav');
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="/admin/orders">Orders</a></li>
    <li class="breadcrumb-item active" aria-current="page"><?= esc(Order::reference($orderId)) ?></li>
</ol></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h2 mb-1"><?= esc($order['title']) ?></h1>
        <p class="text-body-secondary mb-0"><?= esc(Order::reference($orderId)) ?> ·
            <?= $order['order_type'] === 'direct' ? 'Direct order' : 'Quotation request' ?> ·
            received <?= esc(format_datetime($order['created_at'])) ?></p>
    </div>
    <span class="badge text-bg-primary fs-6"><?= esc(Order::statusLabel($order['status'])) ?></span>
</div>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>

<?php if ($order['company_status'] === 'unverified'): ?>
    <div class="alert alert-warning">
        <strong>Sent by a visitor without an account.</strong> Confirm who they are by phone or WhatsApp before relying on the details.
        <?php if ($matches !== []): ?>
            <br>Their phone or email matches an existing client account:
            <?php foreach ($matches as $match): ?><strong><?= esc($match['company_name']) ?></strong> (<?= esc($match['name']) ?>) <?php endforeach; ?>.
            <?php if (Auth::isSuperAdmin()): ?>Once you have confirmed it is the same client, <a href="/admin/clients/view?id=<?= (int) $order['company_id'] ?>&amp;merge_into=<?= (int) $matches[0]['company_id'] ?>#merge">merge this request into their account</a>.<?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="row g-4">
<div class="col-lg-8">

    <section class="card mb-4" aria-labelledby="stage-heading"><div class="card-body">
        <h2 class="h5" id="stage-heading">Stage</h2>
        <ol class="list-inline small mb-3">
            <?php foreach (Order::STATUSES as $key => $text): ?>
                <li class="list-inline-item mb-1"><span class="badge <?= $key === $order['status'] ? 'text-bg-primary' : 'text-bg-light border' ?>"><?= esc($text) ?></span></li>
            <?php endforeach; ?>
        </ol>
        <?php $nextStages = OrderLifecycle::nextStages($order); ?>
        <?php if ($canManageOrder): ?>
            <form method="post" action="/admin/orders/view" class="row g-2 align-items-end">
                <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                <input type="hidden" name="from_status" value="<?= esc($order['status']) ?>">
                <div class="col-md-5">
                    <label class="form-label small" for="to_status">Move to</label>
                    <select class="form-select<?= invalid_class($errors, 'to_status') ?>" id="to_status" name="to_status">
                        <?php foreach ($nextStages as $stage): ?><option value="<?= esc($stage) ?>"><?= esc(Order::statusLabel($stage)) ?></option><?php endforeach; ?>
                        <?php if ($isSuperAdmin): ?>
                            <optgroup label="Correction (note required)">
                                <?php foreach (Order::STATUSES as $key => $text): ?>
                                    <?php if ($key !== $order['status'] && !in_array($key, $nextStages, true)): ?><option value="<?= esc($key) ?>"><?= esc($text) ?></option><?php endif; ?>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                    <?= field_error($errors, 'to_status') ?>
                </div>
                <div class="col-md-5">
                    <label class="form-label small" for="status_note">Note (optional; shown in the history)</label>
                    <input class="form-control<?= invalid_class($errors, 'status_note') ?>" id="status_note" name="status_note" maxlength="1000" value="<?= $failedAction === 'change_status' ? old($values, 'status_note') : '' ?>">
                    <?= field_error($errors, 'status_note') ?>
                </div>
                <div class="col-md-2"><button class="btn btn-primary w-100" name="action" value="change_status"<?= $nextStages === [] && !$isSuperAdmin ? ' disabled' : '' ?>>Update</button></div>
            </form>
            <?php if ($order['status'] === 'quotation_sent'): ?>
                <p class="small text-body-secondary mt-2 mb-0">The order moves on when the client accepts or declines the quotation.</p>
            <?php elseif (in_array($order['status'], ['order_received', 'brief_under_review'], true) && $needsQuotation): ?>
                <p class="small text-body-secondary mt-2 mb-0">Sending the quotation below moves the order to <em>Quotation sent</em>.</p>
            <?php endif; ?>
        <?php else: ?>
            <p class="small text-body-secondary mb-0">You can view this order. Changing its stage needs the <em>manage orders</em> permission.</p>
        <?php endif; ?>
    </section>

    <?php if ($needsQuotation): ?>
    <section class="card mb-4" aria-labelledby="quote-heading"><div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
            <h2 class="h5" id="quote-heading">Quotation</h2>
            <?php if ($quotation !== null): ?><span class="badge text-bg-<?= $quoteBadge[$quotation['status']] ?>"><?= esc(label($quotation['status'])) ?></span><?php endif; ?>
        </div>
        <?php if ($quotation === null): ?>
            <p class="text-body-secondary">No quotation yet.</p>
        <?php else: ?>
            <dl class="row small mb-3">
                <dt class="col-sm-4">First amount quoted</dt><dd class="col-sm-8"><?= esc(money($quotation['initial_amount'], $quotation['currency'])) ?><?= $quotation['first_sent_at'] !== null ? ' · sent ' . esc(format_datetime($quotation['first_sent_at'])) : '' ?></dd>
                <dt class="col-sm-4">Final agreed amount</dt><dd class="col-sm-8"><?= $quotation['final_agreed_amount'] !== null ? '<strong>' . esc(money($quotation['final_agreed_amount'], $quotation['currency'])) . '</strong> · ' . esc(format_datetime($quotation['decided_at'])) : '—' ?></dd>
                <?php if ($quotation['status'] === 'sent'): ?><dt class="col-sm-4">Valid until</dt><dd class="col-sm-8"><?= esc(format_date($quotation['valid_until'])) ?></dd><?php endif; ?>
            </dl>

            <?php foreach ($revisions as $revision): ?>
                <details class="border rounded p-2 mb-2"<?= $revision === $revisions[0] ? ' open' : '' ?>>
                    <summary>
                        Revision <?= (int) $revision['revision_no'] ?>: <strong><?= esc(money($revision['amount'], $quotation['currency'])) ?></strong>
                        <span class="small text-body-secondary">· <?= $revision['sent_at'] !== null ? 'sent ' . esc(format_datetime($revision['sent_at'])) : 'draft, not sent' ?> · by <?= esc($revision['created_by_name']) ?></span>
                    </summary>
                    <?php if ($revision['line_items'] !== []): ?>
                        <table class="table table-sm small mt-2 mb-2">
                            <thead><tr><th scope="col">Item</th><th scope="col" class="text-end">Qty</th><th scope="col" class="text-end">Unit price</th><th scope="col" class="text-end">Total</th></tr></thead>
                            <tbody>
                            <?php foreach ($revision['line_items'] as $line): ?>
                                <tr><td><?= esc((string) $line['description']) ?></td><td class="text-end"><?= (int) $line['quantity'] ?></td>
                                    <td class="text-end"><?= esc(money((string) $line['unit_price'], $quotation['currency'])) ?></td><td class="text-end"><?= esc(money((string) $line['total'], $quotation['currency'])) ?></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                    <?php if ($revision['scope_notes'] !== null): ?><p class="small mt-2 mb-1"><?= nl2br(esc($revision['scope_notes'])) ?></p><?php endif; ?>
                    <p class="small text-body-secondary mb-0">Valid until <?= esc(format_date($revision['valid_until'])) ?></p>
                </details>
            <?php endforeach; ?>

            <?php if ($decisions !== []): ?>
                <h3 class="h6 mt-3">Client decisions</h3>
                <ul class="small">
                <?php foreach ($decisions as $decision): ?>
                    <li><strong><?= $decision['decision'] === 'accepted' ? 'Accepted' : 'Declined' ?></strong> revision <?= (int) $decision['revision_no'] ?> (<?= esc(money($decision['amount'], $quotation['currency'])) ?>)
                        on <?= esc(format_datetime($decision['created_at'])) ?>:
                        <?= $decision['method'] === 'client_portal'
                            ? 'by ' . esc($decision['decided_by_name']) . ' in their account' . ($decision['ip_address'] !== null ? ' (IP ' . esc($decision['ip_address']) . ')' : '')
                            : 'recorded by ' . esc($decision['decided_by_name']) . ' from ' . esc($channelLabels[$decision['channel']] ?? (string) $decision['channel']) ?>
                        <?= $decision['note'] !== null ? '. “' . esc($decision['note']) . '”' : '' ?>
                        <?= $decision['evidence_file_id'] !== null ? ' · <a href="/admin/files/download?id=' . (int) $decision['evidence_file_id'] . '">evidence</a>' : '' ?></li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($canManageQuotes): ?>
            <?php if ($latestDraft !== null && $canRevise): ?>
                <form method="post" action="/admin/orders/view" class="mb-3">
                    <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                    <button class="btn btn-primary" name="action" value="send_draft">Send revision <?= (int) $latestDraft['revision_no'] ?> to the client</button>
                </form>
            <?php endif; ?>

            <?php if ($quotation !== null && $quotation['status'] === 'sent' && $latestSent !== null): ?>
                <details class="border rounded p-3 mb-3"<?= $failedAction === 'record_decision' ? ' open' : '' ?>>
                    <summary class="fw-semibold">Record the client's decision on revision <?= (int) $latestSent['revision_no'] ?></summary>
                    <p class="small text-body-secondary mt-2">Use this when the client tells you by WhatsApp, phone, email or in person. Clients can also accept in their own account.</p>
                    <form method="post" action="/admin/orders/view" enctype="multipart/form-data" class="row g-2" novalidate>
                        <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                        <input type="hidden" name="revision_id" value="<?= (int) $latestSent['id'] ?>">
                        <div class="col-md-4">
                            <label class="form-label small" for="decision_channel">How they told you</label>
                            <select class="form-select form-select-sm<?= invalid_class($errors, 'decision_channel') ?>" id="decision_channel" name="decision_channel">
                                <option value="">Choose…</option>
                                <?php foreach ($channelLabels as $key => $text): ?><option value="<?= esc($key) ?>"><?= esc($text) ?></option><?php endforeach; ?>
                            </select>
                            <?= field_error($errors, 'decision_channel') ?>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small" for="decision_note">Who decided and when</label>
                            <input class="form-control form-control-sm<?= invalid_class($errors, 'decision_note') ?>" id="decision_note" name="decision_note" maxlength="2000">
                            <?= field_error($errors, 'decision_note') ?>
                        </div>
                        <div class="col-12">
                            <label class="form-label small" for="decision_evidence">Evidence, e.g. a screenshot (optional)</label>
                            <input class="form-control form-control-sm" type="file" id="decision_evidence" name="decision_evidence" accept="<?= esc(FileStorage::acceptAttribute('staff')) ?>">
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button class="btn btn-sm btn-success" name="decision" value="accepted" data-confirm="Record that the client accepted <?= esc(money($latestSent['amount'], $quotation['currency'])) ?>?">Client accepted</button>
                            <button class="btn btn-sm btn-outline-danger" name="decision" value="rejected">Client declined</button>
                            <input type="hidden" name="action" value="record_decision">
                        </div>
                    </form>
                </details>
            <?php endif; ?>

            <?php if ($canRevise): ?>
                <details class="border rounded p-3"<?= $failedAction === 'create_revision' || $quotation === null ? ' open' : '' ?>>
                    <summary class="fw-semibold"><?= $quotation === null ? 'Prepare the quotation' : 'Create a new revision' ?></summary>
                    <form method="post" action="/admin/orders/view" class="mt-3" novalidate>
                        <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                        <input type="hidden" name="action" value="create_revision">
                        <fieldset class="mb-3">
                            <legend class="h6">Line items <span class="small fw-normal text-body-secondary">(optional; the total is calculated from them)</span></legend>
                            <?php if (isset($errors['lines'])): ?><div class="text-danger small mb-2"><?= esc($errors['lines']) ?></div><?php endif; ?>
                            <?php foreach ($lineRows as $index => $line): ?>
                                <div class="row g-2 mb-2">
                                    <div class="col-6"><input class="form-control form-control-sm" name="line_description[]" maxlength="255" aria-label="Line <?= $index + 1 ?> description" placeholder="Description" value="<?= esc($line['description']) ?>"></div>
                                    <div class="col-2"><input class="form-control form-control-sm" name="line_quantity[]" inputmode="numeric" aria-label="Line <?= $index + 1 ?> quantity" placeholder="Qty" value="<?= esc($line['quantity']) ?>"></div>
                                    <div class="col-4"><input class="form-control form-control-sm" name="line_unit_price[]" inputmode="decimal" aria-label="Line <?= $index + 1 ?> unit price" placeholder="Unit price (KES)" value="<?= esc($line['unit_price']) ?>"></div>
                                </div>
                            <?php endforeach; ?>
                        </fieldset>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small" for="amount">Or a single total (KES)</label>
                                <input class="form-control<?= invalid_class($errors, 'amount') ?>" id="amount" name="amount" inputmode="decimal" value="<?= $formValue('amount') ?>">
                                <?= field_error($errors, 'amount') ?>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small" for="valid_until">Valid until</label>
                                <input class="form-control<?= invalid_class($errors, 'valid_until') ?>" type="date" id="valid_until" name="valid_until" value="<?= $formValue('valid_until', QuotationService::defaultValidUntil()) ?>">
                                <?= field_error($errors, 'valid_until') ?>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small" for="scope_notes">Scope and terms (shown to the client)</label>
                            <textarea class="form-control<?= invalid_class($errors, 'scope_notes') ?>" id="scope_notes" name="scope_notes" rows="4" maxlength="10000"><?= $failedAction === 'create_revision' ? old($values, 'scope_notes') : esc((string) ($revisions[0]['scope_notes'] ?? '')) ?></textarea>
                            <div class="form-text">What is included, number of revision rounds, delivery time, payment terms.</div>
                            <?= field_error($errors, 'scope_notes') ?>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-primary" name="submit_mode" value="send">Send to client</button>
                            <button class="btn btn-outline-secondary" name="submit_mode" value="draft">Save as draft</button>
                        </div>
                        <p class="small text-body-secondary mt-2 mb-0">Revisions cannot be edited once saved; to change one, create a new revision. The first amount sent is kept as the initial quote.</p>
                    </form>
                </details>
            <?php endif; ?>
        <?php elseif ($quotation === null || $quotation['status'] !== 'accepted'): ?>
            <p class="small text-body-secondary mb-0">Preparing quotations needs the <em>manage quotations</em> permission.</p>
        <?php endif; ?>
    </div></section>
    <?php endif; ?>

    <section class="card mb-4" aria-labelledby="payments-heading"><div class="card-body">
        <h2 class="h5" id="payments-heading">Payments</h2>
        <?php if ($payments === []): ?><p class="text-body-secondary">No payments recorded.</p><?php endif; ?>
        <?php if ($payments !== []): ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle small">
                <thead><tr><th scope="col">Receipt</th><th scope="col">Paid on</th><th scope="col">Method</th><th scope="col">Reference</th><th scope="col" class="text-end">Amount</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                <?php foreach ($payments as $payment): ?>
                    <tr class="<?= $payment['status'] === 'voided' ? 'text-body-secondary' : '' ?>">
                        <td><a href="/admin/payments/receipt?id=<?= (int) $payment['id'] ?>"><?= esc(Payment::receiptNumber($payment)) ?></a>
                            <?php if ($payment['status'] === 'voided'): ?><br><span class="badge text-bg-secondary">Voided</span><?php endif; ?></td>
                        <td><?= esc(format_date($payment['paid_on'])) ?></td>
                        <td><?= esc(Payment::methodLabel($payment['method'])) ?></td>
                        <td><?= esc((string) ($payment['reference'] ?? '—')) ?></td>
                        <td class="text-end<?= $payment['status'] === 'voided' ? ' text-decoration-line-through' : '' ?>"><?= esc(money($payment['amount'], $payment['currency'])) ?></td>
                        <td class="text-end">
                            <?php if ($payment['proof_file_id'] !== null): ?><a href="/admin/files/download?id=<?= (int) $payment['proof_file_id'] ?>">proof</a><?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($payment['status'] === 'voided'): ?>
                        <tr class="text-body-secondary"><td colspan="6" class="small">Voided <?= esc(format_datetime($payment['voided_at'])) ?> by <?= esc((string) $payment['voided_by_name']) ?>: <?= esc((string) $payment['void_reason']) ?></td></tr>
                    <?php elseif ($canManagePayments): ?>
                        <tr><td colspan="6" class="border-0 pt-0">
                            <details><summary class="small text-danger">Void this payment</summary>
                                <form method="post" action="/admin/orders/view" class="d-flex gap-2 mt-1" data-confirm="Void receipt <?= esc(Payment::receiptNumber($payment)) ?>? It will no longer count towards the balance.">
                                    <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                                    <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                    <label class="visually-hidden" for="void-<?= (int) $payment['id'] ?>">Reason</label>
                                    <input class="form-control form-control-sm" id="void-<?= (int) $payment['id'] ?>" name="void_reason" maxlength="500" placeholder="Reason, e.g. wrong amount entered" required>
                                    <button class="btn btn-sm btn-outline-danger" name="action" value="void_payment">Void</button>
                                </form>
                            </details>
                        </td></tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <?php if (isset($errors['void_reason'])): ?><div class="text-danger small mb-2" role="alert"><?= esc($errors['void_reason']) ?></div><?php endif; ?>

        <?php if ($canManagePayments): ?>
            <details class="border rounded p-3"<?= $failedAction === 'record_payment' ? ' open' : '' ?>>
                <summary class="fw-semibold">Record a payment</summary>
                <form method="post" action="/admin/orders/view" enctype="multipart/form-data" class="row g-2 mt-2" novalidate>
                    <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                    <div class="col-md-4">
                        <label class="form-label small" for="pay_amount">Amount (<?= esc($order['currency']) ?>)</label>
                        <input class="form-control<?= invalid_class($errors, 'amount') ?>" id="pay_amount" name="amount" inputmode="decimal" value="<?= $failedAction === 'record_payment' ? old($values, 'amount') : esc((string) ($paymentSummary['balance'] !== null && $paymentSummary['balance'] !== '0.00' ? $paymentSummary['balance'] : '')) ?>">
                        <?= field_error($errors, 'amount') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small" for="paid_on">Date received</label>
                        <input class="form-control<?= invalid_class($errors, 'paid_on') ?>" type="date" id="paid_on" name="paid_on" max="<?= esc(PaymentService::today()) ?>" value="<?= $failedAction === 'record_payment' ? old($values, 'paid_on') : esc(PaymentService::today()) ?>">
                        <?= field_error($errors, 'paid_on') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small" for="method">Method</label>
                        <select class="form-select<?= invalid_class($errors, 'method') ?>" id="method" name="method">
                            <?php foreach (Payment::METHODS as $key => $text): ?>
                                <option value="<?= esc($key) ?>"<?= ($failedAction === 'record_payment' && ($values['method'] ?? '') === $key) ? ' selected' : '' ?>><?= esc($text) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'method') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="reference">Reference (M-Pesa code, bank reference, cheque number)</label>
                        <input class="form-control<?= invalid_class($errors, 'reference') ?>" id="reference" name="reference" maxlength="100" autocomplete="off" value="<?= $failedAction === 'record_payment' ? old($values, 'reference') : '' ?>">
                        <?= field_error($errors, 'reference') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="proof">Proof, e.g. M-Pesa message screenshot (optional)</label>
                        <input class="form-control" type="file" id="proof" name="proof" accept="<?= esc(FileStorage::acceptAttribute('staff')) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small" for="pay_notes">Notes (optional)</label>
                        <input class="form-control<?= invalid_class($errors, 'notes') ?>" id="pay_notes" name="notes" maxlength="1000" value="<?= $failedAction === 'record_payment' ? old($values, 'notes') : '' ?>">
                        <?= field_error($errors, 'notes') ?>
                    </div>
                    <?php if (isset($errors['confirm_overpayment'])): ?>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input is-invalid" type="checkbox" id="confirm_overpayment" name="confirm_overpayment" value="1">
                                <label class="form-check-label small" for="confirm_overpayment"><?= esc($errors['confirm_overpayment']) ?></label>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="col-12"><button class="btn btn-primary" name="action" value="record_payment">Record payment</button></div>
                    <p class="small text-body-secondary mb-0">Payments cannot be edited or deleted. If you make a mistake, void the payment with a reason and record it again.</p>
                </form>
            </details>
        <?php else: ?>
            <p class="small text-body-secondary mb-0">Recording payments needs the <em>manage payments</em> permission.</p>
        <?php endif; ?>
    </div></section>

    <?php if ($items !== []): ?>
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Items</h2>
        <?php foreach ($items as $item): ?>
            <div class="mb-2">
                <p class="mb-1 fw-semibold"><?= esc($item['item_name']) ?> × <?= (int) $item['quantity'] ?></p>
                <p class="small mb-1">
                    <?= $item['unit_price'] !== null ? esc(money($item['unit_price'], $order['currency'])) . ' each · total ' . esc(money($item['line_total'], $order['currency'])) : 'Price to be quoted (' . esc(label($item['pricing_type'])) . ' pricing)' ?>
                </p>
                <?php if ($item['specifications'] !== []): ?>
                    <dl class="row small mb-0">
                        <?php foreach ($item['specifications'] as $answer): ?>
                            <dt class="col-sm-4"><?= esc((string) $answer['label']) ?></dt><dd class="col-sm-8"><?= esc((string) $answer['value']) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div></section>
    <?php endif; ?>

    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Brief</h2>
        <?php foreach (preg_split('/\R{2,}/', trim((string) $order['brief'])) ?: [] as $paragraph): ?>
            <p><?= nl2br(esc($paragraph)) ?></p>
        <?php endforeach; ?>
        <?php if ($order['reference_project_id'] !== null): ?>
            <p class="mb-0 small">Referenced project: <a href="/admin/projects/view?id=<?= (int) $order['reference_project_id'] ?>"><?= esc((string) $order['reference_title']) ?></a></p>
        <?php endif; ?>
    </div></section>

    <section class="card mb-4" aria-labelledby="files-heading"><div class="card-body">
        <h2 class="h5" id="files-heading">Files</h2>
        <?php if (isset($errors['delete_reason'])): ?><div class="text-danger small mb-2" role="alert"><?= esc($errors['delete_reason']) ?></div><?php endif; ?>
        <?php if ($fileGroups === []): ?><p class="text-body-secondary">No files.</p><?php endif; ?>
        <?php foreach ($fileGroups as $group): ?>
            <?php $latest = $group['latest']; ?>
            <div class="border-top pt-2 mt-2">
                <p class="mb-1">
                    <a href="/admin/files/download?id=<?= (int) $latest['id'] ?>"><?= esc((string) ($latest['title'] ?? $latest['original_name'])) ?></a>
                    <span class="badge text-bg-light border"><?= esc(ClientFileService::categoryLabel($latest['category'])) ?></span>
                    <?php if ((int) $latest['version_no'] > 1): ?><span class="badge text-bg-info">v<?= (int) $latest['version_no'] ?></span><?php endif; ?>
                    <?php if (!$latest['client_visible']): ?><span class="badge text-bg-secondary">Staff only</span><?php endif; ?>
                </p>
                <p class="small text-body-secondary mb-1"><?= esc($latest['original_name']) ?> · <?= esc(format_bytes((int) $latest['size_bytes'])) ?> · <?= esc(format_datetime($latest['created_at'])) ?><?= $latest['uploaded_by_name'] !== null ? ' · ' . esc($latest['uploaded_by_name']) : '' ?></p>
                <?php if ($latest['note'] !== null): ?><p class="small mb-1"><?= esc($latest['note']) ?></p><?php endif; ?>
                <?php if (count($group['versions']) > 1): ?>
                    <details class="small"><summary>Earlier versions (<?= count($group['versions']) - 1 ?>)</summary>
                        <ul class="mb-1">
                        <?php foreach (array_slice($group['versions'], 1) as $version): ?>
                            <li><a href="/admin/files/download?id=<?= (int) $version['id'] ?>">v<?= (int) $version['version_no'] ?>: <?= esc($version['original_name']) ?></a> · <?= esc(format_datetime($version['created_at'])) ?></li>
                        <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
                <?php if ($isSuperAdmin): ?>
                    <details class="small"><summary class="text-danger">Remove the latest version</summary>
                        <form method="post" action="/admin/orders/view" class="d-flex gap-2 mt-1" data-confirm="Remove this file from the record? The stored copy is kept.">
                            <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>"><input type="hidden" name="file_id" value="<?= (int) $latest['id'] ?>">
                            <label class="visually-hidden" for="del-<?= (int) $latest['id'] ?>">Reason</label>
                            <input class="form-control form-control-sm" id="del-<?= (int) $latest['id'] ?>" name="delete_reason" maxlength="255" placeholder="Reason" required>
                            <button class="btn btn-sm btn-outline-danger" name="action" value="delete_file">Remove</button>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php if ($canUpload): ?>
            <details class="border rounded p-3 mt-3"<?= $failedAction === 'upload_file' ? ' open' : '' ?>>
                <summary class="fw-semibold">Upload a draft, final artwork or print file</summary>
                <form method="post" action="/admin/orders/view" enctype="multipart/form-data" class="row g-2 mt-2" novalidate>
                    <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                    <div class="col-md-4">
                        <label class="form-label small" for="file_category">Kind</label>
                        <select class="form-select form-select-sm<?= invalid_class($errors, 'category') ?>" id="file_category" name="category">
                            <?php foreach (ClientFileService::ORDER_CATEGORIES as $key => $text): ?>
                                <option value="<?= esc($key) ?>"<?= ($failedAction === 'upload_file' && ($values['category'] ?? '') === $key) ? ' selected' : '' ?>><?= esc($text) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'category') ?>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small" for="file_title">Title</label>
                        <input class="form-control form-control-sm<?= invalid_class($errors, 'title') ?>" id="file_title" name="title" maxlength="255" placeholder="e.g. Logo concepts, round 1" value="<?= $failedAction === 'upload_file' ? old($values, 'title') : '' ?>">
                        <?= field_error($errors, 'title') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="version_of">New version of (optional)</label>
                        <select class="form-select form-select-sm<?= invalid_class($errors, 'version_of') ?>" id="version_of" name="version_of">
                            <option value="">No, a new file</option>
                            <?php foreach ($fileGroups as $group): ?>
                                <?php if (isset(ClientFileService::ORDER_CATEGORIES[$group['latest']['category']])): ?>
                                    <option value="<?= (int) $group['latest']['id'] ?>"><?= esc((string) ($group['latest']['title'] ?? $group['latest']['original_name'])) ?> (v<?= (int) $group['latest']['version_no'] ?>)</option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'version_of') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="upload_file">File (up to <?= esc(format_bytes(FileStorage::maxBytes('staff'))) ?>)</label>
                        <input class="form-control form-control-sm<?= invalid_class($errors, 'file') ?>" type="file" id="upload_file" name="file" accept="<?= esc(FileStorage::acceptAttribute('staff')) ?>">
                        <?= field_error($errors, 'file') ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label small" for="file_note">Note (optional)</label>
                        <input class="form-control form-control-sm" id="file_note" name="note" maxlength="1000">
                    </div>
                    <div class="col-12 form-check ms-1">
                        <input class="form-check-input" type="checkbox" id="file_client_visible" name="client_visible" value="1" checked>
                        <label class="form-check-label small" for="file_client_visible">Show in the client's account (they request a download through the studio)</label>
                    </div>
                    <div class="col-12"><button class="btn btn-sm btn-primary" name="action" value="upload_file">Upload</button></div>
                </form>
            </details>
        <?php endif; ?>
    </div></section>

    <section class="card mb-4" aria-labelledby="print-heading"><div class="card-body">
        <h2 class="h5" id="print-heading">Print specifications</h2>
        <?php if ($printSpecs === []): ?><p class="text-body-secondary">None recorded.</p><?php endif; ?>
        <?php foreach ($printSpecs as $index => $spec): ?>
            <?php if ($index === 1): ?><details class="small mb-2"><summary>Earlier versions (<?= count($printSpecs) - 1 ?>)</summary><?php endif; ?>
            <div class="<?= $index === 0 ? '' : 'border-top pt-2 mt-2' ?>">
                <p class="small text-body-secondary mb-1">Version <?= (int) $spec['version_no'] ?> · <?= esc(format_datetime($spec['created_at'])) ?> · <?= esc($spec['recorded_by_name']) ?></p>
                <?php View::partial('print-spec', ['spec' => $spec]); ?>
            </div>
            <?php if ($index > 0 && $index === count($printSpecs) - 1): ?></details><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($canManageOrder): ?>
            <details class="border rounded p-3 mt-2"<?= $failedAction === 'record_print_spec' ? ' open' : '' ?>>
                <summary class="fw-semibold"><?= $printSpecs === [] ? 'Record print specifications' : 'Record a changed version' ?></summary>
                <?php $specDefault = static fn (string $field, string $column) => $failedAction === 'record_print_spec' ? old($values, $field) : esc((string) ($printSpecs[0][$column] ?? '')); ?>
                <form method="post" action="/admin/orders/view" class="row g-2 mt-2" novalidate>
                    <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                    <?php foreach ([['finished_size', 'finished_size', 'Finished size', 'e.g. A5, 85 x 55 mm', 100], ['material', 'material', 'Paper or material', 'e.g. 350gsm matte art card', 150],
                                    ['colour_mode', 'colour_mode', 'Colours', 'e.g. CMYK + Pantone 186C', 60], ['finish', 'finish', 'Finish', 'e.g. matte lamination, spot UV', 150]] as [$field, $column, $text, $placeholder, $max]): ?>
                        <div class="col-md-6">
                            <label class="form-label small" for="<?= $field ?>"><?= esc($text) ?></label>
                            <input class="form-control form-control-sm<?= invalid_class($errors, $field) ?>" id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $max ?>" placeholder="<?= esc($placeholder) ?>" value="<?= $specDefault($field, $column) ?>">
                            <?= field_error($errors, $field) ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="col-md-4">
                        <label class="form-label small" for="sides">Sides</label>
                        <?php $currentSides = $failedAction === 'record_print_spec' ? (string) ($values['sides'] ?? '') : (string) ($printSpecs[0]['sides'] ?? ''); ?>
                        <select class="form-select form-select-sm<?= invalid_class($errors, 'sides') ?>" id="sides" name="sides">
                            <option value="">—</option>
                            <option value="single"<?= $currentSides === 'single' ? ' selected' : '' ?>>Single-sided</option>
                            <option value="double"<?= $currentSides === 'double' ? ' selected' : '' ?>>Double-sided</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small" for="spec_quantity">Quantity</label>
                        <input class="form-control form-control-sm<?= invalid_class($errors, 'spec_quantity') ?>" id="spec_quantity" name="spec_quantity" inputmode="numeric" value="<?= $specDefault('spec_quantity', 'quantity') ?>">
                        <?= field_error($errors, 'spec_quantity') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small" for="bleed_mm">Bleed (mm)</label>
                        <input class="form-control form-control-sm<?= invalid_class($errors, 'bleed_mm') ?>" id="bleed_mm" name="bleed_mm" inputmode="decimal" value="<?= $specDefault('bleed_mm', 'bleed_mm') ?>">
                        <?= field_error($errors, 'bleed_mm') ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label small" for="spec_notes">Notes</label>
                        <textarea class="form-control form-control-sm" id="spec_notes" name="spec_notes" rows="2" maxlength="5000"><?= $specDefault('spec_notes', 'notes') ?></textarea>
                    </div>
                    <div class="col-12"><button class="btn btn-sm btn-outline-primary" name="action" value="record_print_spec">Save as version <?= count($printSpecs) + 1 ?></button></div>
                </form>
            </details>
        <?php endif; ?>
    </div></section>

    <section class="card mb-4" aria-labelledby="notes-heading"><div class="card-body">
        <h2 class="h5" id="notes-heading">Notes, instructions and agreements</h2>
        <p class="small text-body-secondary">Record what was agreed in conversations outside the platform. Notes cannot be edited or deleted later.</p>
        <?php if ($canManageOrder): ?>
            <form method="post" action="/admin/orders/view" class="row g-2 mb-3" novalidate>
                <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                <div class="col-md-4">
                    <label class="form-label small" for="note_type">Type</label>
                    <select class="form-select form-select-sm" id="note_type" name="note_type">
                        <?php foreach ($noteTypes as $key => $text): ?><option value="<?= esc($key) ?>"<?= ($failedAction === 'add_note' && ($values['note_type'] ?? '') === $key) ? ' selected' : '' ?>><?= esc($text) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small" for="note_channel">Where it was said</label>
                    <select class="form-select form-select-sm" id="note_channel" name="channel">
                        <option value="">Not applicable</option>
                        <?php foreach ($channelLabels as $key => $text): ?><option value="<?= esc($key) ?>"><?= esc($text) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="client_visible" name="client_visible" value="1" checked>
                        <label class="form-check-label small" for="client_visible">Client can see this note</label>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label small visually-hidden" for="body">Note</label>
                    <textarea class="form-control form-control-sm<?= invalid_class($errors, 'body') ?>" id="body" name="body" rows="3" maxlength="5000" placeholder="e.g. Client confirmed the gold colour and asked for delivery by 20 Dec."><?= $failedAction === 'add_note' ? old($values, 'body') : '' ?></textarea>
                    <?= field_error($errors, 'body') ?>
                </div>
                <div class="col-12"><button class="btn btn-sm btn-outline-primary" name="action" value="add_note">Add note</button></div>
            </form>
        <?php endif; ?>
        <?php if ($notes === []): ?><p class="small text-body-secondary mb-0">No notes yet.</p><?php endif; ?>
        <?php foreach ($notes as $note): ?>
            <div class="border-top pt-2 mt-2">
                <p class="small mb-1"><span class="badge text-bg-light border"><?= esc($noteTypes[$note['note_type']] ?? $note['note_type']) ?></span>
                    <?= esc($note['created_by_name']) ?> · <?= esc(format_datetime($note['created_at'])) ?>
                    <?= $note['channel'] !== null ? ' · ' . esc($channelLabels[$note['channel']] ?? $note['channel']) : '' ?>
                    <?= $note['client_visible'] ? '' : ' · <em>staff only</em>' ?></p>
                <p class="mb-0"><?= nl2br(esc($note['body'])) ?></p>
            </div>
        <?php endforeach; ?>
    </div></section>
</div>

<div class="col-lg-4">
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Client</h2>
        <p class="mb-1 fw-semibold"><a href="/admin/clients/view?id=<?= (int) $order['company_id'] ?>"><?= esc($order['company_name']) ?></a></p>
        <p class="small mb-1"><?= esc((string) ($order['company_contact'] ?? $order['client_name'] ?? '')) ?></p>
        <p class="small mb-1"><?= esc((string) ($order['company_phone'] ?? '')) ?></p>
        <p class="small mb-0"><?= esc((string) ($order['company_email'] ?? '')) ?></p>
        <?php if ($order['client_user_id'] !== null && $isSuperAdmin): ?>
            <p class="small mt-2 mb-0">Account: <?= esc(label((string) $order['client_status'])) ?>
                <?php if ($order['client_status'] === 'pending'): ?> · <a href="/admin/access-codes?user=<?= (int) $order['client_user_id'] ?>">Issue access code</a><?php endif; ?></p>
        <?php endif; ?>
    </div></section>
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Price</h2>
        <?php if ($order['agreed_amount'] !== null): ?>
            <p class="mb-2">Agreed: <strong><?= esc(money($order['agreed_amount'], $order['currency'])) ?></strong>
                <span class="small text-body-secondary">(<?= $order['agreed_source'] === 'catalog_fixed' ? 'catalog price' : 'accepted quotation' ?>, <?= esc(format_date($order['agreed_at'])) ?>)</span></p>
        <?php else: ?>
            <p class="mb-2 text-body-secondary">Not agreed yet. A quotation is needed.</p>
        <?php endif; ?>
        <dl class="row small mb-0">
            <dt class="col-6">Paid</dt><dd class="col-6 text-end"><?= esc(money($paymentSummary['paid'], $order['currency'])) ?></dd>
            <?php if ($paymentSummary['balance'] !== null): ?>
                <dt class="col-6">Balance due</dt><dd class="col-6 text-end fw-semibold"><?= esc(money($paymentSummary['balance'], $order['currency'])) ?></dd>
            <?php endif; ?>
            <?php if ($paymentSummary['credit'] !== null): ?>
                <dt class="col-6">Credit (overpaid)</dt><dd class="col-6 text-end text-success"><?= esc(money($paymentSummary['credit'], $order['currency'])) ?></dd>
            <?php endif; ?>
        </dl>
    </div></section>
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Assigned designer</h2>
        <p class="small text-body-secondary">For information only; every designer can see every order.</p>
        <?php if ($canManageOrder): ?>
            <?php if (isset($errors['assigned_designer_id'])): ?><div class="text-danger small mb-2" role="alert"><?= esc($errors['assigned_designer_id']) ?></div><?php endif; ?>
            <form method="post" action="/admin/orders/view" class="d-flex gap-2">
                <?= CSRF::field() ?><input type="hidden" name="id" value="<?= $orderId ?>">
                <label class="visually-hidden" for="assigned_designer_id">Assigned designer</label>
                <select class="form-select form-select-sm<?= invalid_class($errors, 'assigned_designer_id') ?>" id="assigned_designer_id" name="assigned_designer_id">
                    <option value="">Nobody</option>
                    <?php foreach ($designers as $designer): ?>
                        <option value="<?= (int) $designer['id'] ?>"<?= (int) $order['assigned_designer_id'] === (int) $designer['id'] ? ' selected' : '' ?>><?= esc($designer['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-sm btn-outline-primary" name="action" value="assign">Save</button>
            </form>
        <?php else: ?>
            <?php $assigned = array_values(array_filter($designers, static fn (array $designer): bool => (int) $designer['id'] === (int) $order['assigned_designer_id'])); ?>
            <p class="mb-0"><?= $assigned !== [] ? esc($assigned[0]['name']) : 'Nobody' ?></p>
        <?php endif; ?>
    </div></section>
    <section class="card"><div class="card-body">
        <h2 class="h5">History</h2>
        <ol class="list-unstyled small mb-0">
        <?php foreach ($history as $entry): ?>
            <li class="mb-2"><strong><?= esc(Order::statusLabel($entry['to_status'])) ?></strong><br>
                <?= esc(format_datetime($entry['changed_at'])) ?> · <?= esc((string) ($entry['changed_by_name'] ?? 'Visitor')) ?>
                <?php if ($entry['note'] !== null): ?><br><span class="text-body-secondary"><?= esc($entry['note']) ?></span><?php endif; ?></li>
        <?php endforeach; ?>
        </ol>
    </div></section>
</div>
</div>
<?php View::end(); ?>

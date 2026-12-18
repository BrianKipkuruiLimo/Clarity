<?php

declare(strict_types=1);

$clientUser = Auth::isClient() ? Auth::user() : null;
$isStaff = Auth::isStaff();
$itemId = is_post() ? post_id('item_id') : query_id('item');
$item = null;
if ($itemId !== null) {
    $item = Catalog::activeItem($itemId);
    if ($item === null) {
        abort(404, 'That service is not available. Please choose another from the catalog.');
    }
}
$referenceId = is_post() ? post_id('reference_project_id') : query_id('reference');
$reference = null;
if ($referenceId !== null && Project::isPublic($referenceId)) {
    $reference = Project::publicBySlug((string) Database::fetchValue('SELECT slug FROM projects WHERE id = :id', ['id' => $referenceId]));
}
$specifications = $item === null ? [] : Catalog::specifications((int) $item['id']);
$canOrderDirect = $item !== null && Catalog::isDirectOrderable($item);
$errors = [];
$values = [];

if (is_post()) {
    if ($isStaff) {
        abort(403, 'Studio staff cannot submit orders from the public order desk.');
    }
    $values = $_POST;
    // Hidden field real visitors never see. Bots that fill it get the normal confirmation
    // page, so they learn nothing, but no order is created.
    if (trim((string) ($_POST['website'] ?? '')) !== '') {
        $_SESSION['_order_received'] = ['order_id' => null, 'order_type' => 'quotation', 'guest' => true];
        redirect('/pos/order/received');
    }
    if ($clientUser === null && !RateLimiter::attempt('guest_enquiry_per_ip', client_ip())) {
        abort(429, 'Too many requests have been sent from your connection. Please try again later, or contact us by phone or WhatsApp.');
    }
    try {
        $result = OrderService::submit($_POST, $_FILES['files'] ?? null, $clientUser);
        $_SESSION['_order_received'] = $result + ['guest' => $clientUser === null];
        redirect('/pos/order/received');
    } catch (ValidationException $exception) {
        $errors = $exception->errors;
    } catch (UploadException $exception) {
        $errors = ['files' => $exception->getMessage()];
    }
}

$selectedType = ($values['order_type'] ?? ($canOrderDirect && $clientUser !== null ? 'direct' : 'quotation'));
$pageTitle = $item === null ? 'Request a quotation' : ($canOrderDirect && $clientUser !== null ? 'Order ' : 'Request a quote: ') . $item['name'];

View::start($pageTitle, ['area' => 'public']);
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="/pos/catalog">Services</a></li>
    <li class="breadcrumb-item active" aria-current="page"><?= esc($item['name'] ?? 'Request a quotation') ?></li>
</ol></nav>
<h1 class="h2"><?= esc($pageTitle) ?></h1>

<?php if ($isStaff): ?>
    <div class="alert alert-info">You are signed in as studio staff. The order desk is for clients and visitors; sign out to try it as a visitor.</div>
<?php else: ?>
<?php if (isset($errors[''])): ?><div class="alert alert-danger" role="alert"><?= esc($errors['']) ?></div><?php endif; ?>
<?php if ($errors !== [] && !isset($errors[''])): ?><div class="alert alert-danger" role="alert">Please check the highlighted fields.</div><?php endif; ?>

<div class="row g-4">
<div class="col-lg-8">
<form method="post" action="/pos/order" enctype="multipart/form-data" novalidate>
    <?= CSRF::field() ?>
    <?php if ($item !== null): ?><input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>"><?php endif; ?>
    <?php if ($reference !== null): ?><input type="hidden" name="reference_project_id" value="<?= (int) $reference['id'] ?>"><?php endif; ?>
    <div class="visually-hidden" aria-hidden="true">
        <label for="website">Leave this empty</label>
        <input id="website" name="website" tabindex="-1" autocomplete="off">
    </div>

    <?php if ($item !== null && $canOrderDirect): ?>
        <?php if ($clientUser !== null): ?>
            <fieldset class="mb-4">
                <legend class="h5">How would you like to proceed?</legend>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="order_type" id="type_direct" value="direct"<?= $selectedType === 'direct' ? ' checked' : '' ?>>
                    <label class="form-check-label" for="type_direct">Order now at <?= esc(money($item['price'])) ?> per <?= esc($item['unit_label']) ?></label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="order_type" id="type_quote" value="quotation"<?= $selectedType === 'quotation' ? ' checked' : '' ?>>
                    <label class="form-check-label" for="type_quote">Ask for a quotation first (e.g. for a different size or a large quantity)</label>
                </div>
            </fieldset>
        <?php else: ?>
            <div class="alert alert-light border">
                This item costs <?= esc(money($item['price'])) ?> per <?= esc($item['unit_label']) ?>.
                <a href="/account/login">Sign in</a> to order it directly, or send this form as a quotation request and we will contact you.
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <h2 class="h5">What you need</h2>
    <?php if ($item === null): ?>
        <div class="mb-3">
            <label class="form-label" for="title">In a few words</label>
            <input class="form-control<?= invalid_class($errors, 'title') ?>" id="title" name="title" maxlength="255" required placeholder="e.g. Logo and signage for a new salon" value="<?= old($values, 'title') ?>">
            <?= field_error($errors, 'title') ?>
        </div>
    <?php else: ?>
        <div class="row g-3 mb-3">
            <div class="col-sm-5">
                <label class="form-label" for="quantity">Quantity (<?= esc($item['unit_label']) ?>)</label>
                <input class="form-control<?= invalid_class($errors, 'quantity') ?>" type="number" id="quantity" name="quantity" required
                       min="<?= (int) $item['min_quantity'] ?>" max="<?= OrderService::MAX_QUANTITY ?>" value="<?= old($values, 'quantity') ?: (int) $item['min_quantity'] ?>">
                <?= field_error($errors, 'quantity') ?>
            </div>
        </div>
        <?php foreach ($specifications as $specification): ?>
            <?php $field = 'spec_' . $specification['id']; $name = 'spec[' . (int) $specification['id'] . ']'; $current = (string) ($values['spec'][$specification['id']] ?? ''); ?>
            <div class="mb-3">
                <?php if ($specification['field_type'] === 'boolean'): ?>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="<?= esc($field) ?>" name="<?= esc($name) ?>" value="1"<?= $current === '1' ? ' checked' : '' ?>>
                        <label class="form-check-label" for="<?= esc($field) ?>"><?= esc($specification['label']) ?></label>
                    </div>
                <?php else: ?>
                    <label class="form-label" for="<?= esc($field) ?>"><?= esc($specification['label']) ?><?= $specification['required'] ? '' : ' <span class="text-body-secondary small">(optional)</span>' ?></label>
                    <?php if ($specification['field_type'] === 'choice'): ?>
                        <select class="form-select<?= invalid_class($errors, $field) ?>" id="<?= esc($field) ?>" name="<?= esc($name) ?>"<?= $specification['required'] ? ' required' : '' ?>>
                            <option value="">Choose…</option>
                            <?php foreach ($specification['choices'] as $choice): ?>
                                <option<?= $current === $choice ? ' selected' : '' ?>><?= esc($choice) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input class="form-control<?= invalid_class($errors, $field) ?>" id="<?= esc($field) ?>" name="<?= esc($name) ?>"
                               <?= $specification['field_type'] === 'number' ? 'type="number" min="0"' : 'maxlength="500"' ?><?= $specification['required'] ? ' required' : '' ?> value="<?= esc($current) ?>">
                    <?php endif; ?>
                    <?= field_error($errors, $field) ?>
                <?php endif; ?>
                <?php if ($specification['help_text'] !== null): ?><div class="form-text"><?= esc($specification['help_text']) ?></div><?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="mb-3">
        <label class="form-label" for="brief">Your brief</label>
        <textarea class="form-control<?= invalid_class($errors, 'brief') ?>" id="brief" name="brief" rows="7" maxlength="10000" required><?= old($values, 'brief') ?></textarea>
        <div class="form-text">What is it for, who is it for, sizes or formats, colours or styles you like, and when you need it.</div>
        <?= field_error($errors, 'brief') ?>
    </div>
    <div class="mb-4">
        <label class="form-label" for="files">Reference files <span class="text-body-secondary small">(optional)</span></label>
        <input class="form-control<?= invalid_class($errors, 'files') ?>" type="file" id="files" name="files[]" multiple accept="<?= esc(FileStorage::acceptAttribute('client')) ?>">
        <div class="form-text">Logos, examples you like, existing artwork, text. Up to <?= (int) Config::get('files.policies.client.max_files') ?> files, <?= esc(format_bytes(FileStorage::maxBytes('client'))) ?> each (<?= esc(FileStorage::allowedList('client')) ?>).<?= $errors !== [] && !isset($errors['files']) ? ' <strong>Please choose your files again.</strong>' : '' ?></div>
        <?= field_error($errors, 'files') ?>
    </div>

    <?php if ($clientUser === null): ?>
        <h2 class="h5">Your details</h2>
        <p class="small text-body-secondary">We will contact you to discuss the brief and send a quotation. Already a client? <a href="/account/login">Sign in</a> so this is added to your account.</p>
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <label class="form-label" for="contact_name">Your name</label>
                <input class="form-control<?= invalid_class($errors, 'contact_name') ?>" id="contact_name" name="contact_name" maxlength="150" autocomplete="name" required value="<?= old($values, 'contact_name') ?>">
                <?= field_error($errors, 'contact_name') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="company_name">Company or business</label>
                <input class="form-control<?= invalid_class($errors, 'company_name') ?>" id="company_name" name="company_name" maxlength="150" autocomplete="organization" required value="<?= old($values, 'company_name') ?>">
                <?= field_error($errors, 'company_name') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="phone">Phone (WhatsApp if possible)</label>
                <input class="form-control<?= invalid_class($errors, 'phone') ?>" type="tel" id="phone" name="phone" autocomplete="tel" required value="<?= old($values, 'phone') ?>">
                <?= field_error($errors, 'phone') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="email">Email <span class="text-body-secondary small">(optional)</span></label>
                <input class="form-control<?= invalid_class($errors, 'email') ?>" type="email" id="email" name="email" autocomplete="email" value="<?= old($values, 'email') ?>">
                <?= field_error($errors, 'email') ?>
            </div>
        </div>
    <?php endif; ?>

    <button class="btn btn-primary btn-lg" type="submit">Send</button>
</form>
</div>
<aside class="col-lg-4">
    <?php if ($reference !== null): ?>
        <div class="card mb-3"><div class="card-body">
            <h2 class="h6">Project you referenced</h2>
            <p class="mb-1"><a href="/project?slug=<?= esc(rawurlencode($reference['slug'])) ?>"><?= esc($reference['title']) ?></a></p>
            <p class="small text-body-secondary mb-2">We will use it as a starting point for your brief.</p>
            <a class="small" href="/pos/order<?= $item !== null ? '?item=' . (int) $item['id'] : '' ?>">Remove reference</a>
            <?= field_error($errors, 'reference_project_id') ?>
        </div></div>
    <?php elseif (isset($errors['reference_project_id'])): ?>
        <div class="alert alert-warning"><?= esc($errors['reference_project_id']) ?></div>
    <?php endif; ?>
    <div class="card bg-body-tertiary border-0"><div class="card-body small">
        <h2 class="h6">What happens next</h2>
        <ol class="ps-3 mb-0">
            <li>We review your brief and contact you by phone, WhatsApp or email.</li>
            <li><?= $canOrderDirect ? 'For set-price orders we confirm the details and payment; otherwise we send a quotation.' : 'We send you a quotation to agree the price.' ?></li>
            <li>Once agreed, design work starts and you review the drafts.</li>
        </ol>
    </div></div>
</aside>
</div>
<?php endif; ?>
<?php View::end(); ?>

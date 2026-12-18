<?php
/** @var array $payment row from Payment::find() */
/** @var string $backLink */
$studio = Company::studio();
$summary = Payment::summary((int) $payment['order_id']);
$voided = $payment['status'] === 'voided';
?>
<div class="d-print-none d-flex justify-content-between mb-3">
    <a href="<?= esc($backLink) ?>">&larr; Back</a>
    <span class="text-body-secondary small">Use your browser's Print command to print or save as PDF.</span>
</div>
<article class="receipt card"><div class="card-body p-4 p-lg-5 position-relative">
    <?php if ($voided): ?><div class="receipt-void" aria-hidden="true">VOID</div><?php endif; ?>
    <div class="d-flex justify-content-between flex-wrap gap-3 mb-4">
        <div>
            <h1 class="h3 mb-1">Payment receipt</h1>
            <p class="mb-0 fs-5"><?= esc(Payment::receiptNumber($payment)) ?></p>
            <?php if ($voided): ?><p class="text-danger fw-semibold mb-0">This receipt was voided on <?= esc(format_date($payment['voided_at'])) ?> and is not valid.</p><?php endif; ?>
        </div>
        <div class="text-md-end">
            <p class="fw-semibold mb-0"><?= esc((string) ($studio['name'] ?? Config::get('app.name'))) ?></p>
            <?php if (!empty($studio['phone'])): ?><p class="small mb-0"><?= esc($studio['phone']) ?></p><?php endif; ?>
            <?php if (!empty($studio['email'])): ?><p class="small mb-0"><?= esc($studio['email']) ?></p><?php endif; ?>
        </div>
    </div>
    <div class="row mb-4">
        <div class="col-sm-6">
            <p class="small text-body-secondary mb-1">Received from</p>
            <p class="fw-semibold mb-0"><?= esc($payment['company_name']) ?></p>
            <?php if ($payment['contact_name'] !== null): ?><p class="small mb-0"><?= esc($payment['contact_name']) ?></p><?php endif; ?>
            <?php if ($payment['company_address'] !== null): ?><p class="small mb-0"><?= nl2br(esc($payment['company_address'])) ?></p><?php endif; ?>
        </div>
        <div class="col-sm-6 text-sm-end">
            <p class="small text-body-secondary mb-1">For</p>
            <p class="mb-0"><?= esc($payment['order_title']) ?></p>
            <p class="small mb-0"><?= esc(Order::reference((int) $payment['order_id'])) ?></p>
        </div>
    </div>
    <table class="table">
        <tbody>
            <tr><th scope="row">Amount received</th><td class="text-end fs-5 fw-semibold"><?= esc(money($payment['amount'], $payment['currency'])) ?></td></tr>
            <tr><th scope="row">Date received</th><td class="text-end"><?= esc(format_date($payment['paid_on'])) ?></td></tr>
            <tr><th scope="row">Method</th><td class="text-end"><?= esc(Payment::methodLabel($payment['method'])) ?></td></tr>
            <?php if ($payment['reference'] !== null): ?><tr><th scope="row">Reference</th><td class="text-end font-monospace"><?= esc($payment['reference']) ?></td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php if ($summary['agreed'] !== null): ?>
        <p class="small mb-1">Order total <?= esc(money($summary['agreed'], $payment['currency'])) ?> · paid to date <?= esc(money($summary['paid'], $payment['currency'])) ?> ·
            <?= $summary['credit'] !== null ? 'credit ' . esc(money($summary['credit'], $payment['currency'])) : 'balance due ' . esc(money($summary['balance'], $payment['currency'])) ?></p>
        <p class="small text-body-secondary">Totals are as of <?= esc(format_date(gmdate('Y-m-d H:i:s'))) ?>.</p>
    <?php endif; ?>
    <p class="small text-body-secondary mb-0">Recorded <?= esc(format_datetime($payment['created_at'])) ?><?= $payment['recorded_by_name'] !== null ? ' by ' . esc($payment['recorded_by_name']) : '' ?>.</p>
</div></article>

<?php

declare(strict_types=1);

// Shown once after submitting; the order number comes from the session, not the URL, so
// nobody can look up other orders by changing a number.
$received = $_SESSION['_order_received'] ?? null;
unset($_SESSION['_order_received']);
if ($received === null) {
    redirect('/pos/catalog');
}
header('Cache-Control: no-store');

View::start('Thank you', ['area' => 'public', 'narrow' => true]);
?>
<h1 class="h2">Thank you, we have received your <?= $received['order_type'] === 'direct' ? 'order' : 'request' ?>.</h1>
<?php if ($received['order_id'] !== null): ?>
    <p class="lead">Your reference is <strong><?= esc(Order::reference((int) $received['order_id'])) ?></strong>. Please quote it when you contact us.</p>
<?php endif; ?>
<p><?= $received['order_type'] === 'direct'
    ? 'We will contact you shortly to confirm the details and payment before we start.'
    : 'We will review your brief and contact you by phone, WhatsApp or email to discuss it and send a quotation.' ?></p>
<?php if ($received['guest']): ?>
    <p class="text-body-secondary">Once we have spoken, we can set up a client account for you, where your orders, artwork and print details are kept for next time.</p>
    <a class="btn btn-primary" href="/gallery">Back to the gallery</a>
<?php else: ?>
    <a class="btn btn-primary" href="/account/dashboard">Go to my account</a>
<?php endif; ?>
<?php View::end(); ?>

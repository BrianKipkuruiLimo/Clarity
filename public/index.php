<?php

declare(strict_types=1);

// Let PHP's built-in development server serve real files (CSS, JS) directly.
if (PHP_SAPI === 'cli-server') {
    $requested = realpath(__DIR__ . rawurldecode((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH)));
    if ($requested !== false && is_file($requested) && str_starts_with($requested, __DIR__ . '/')
        && $requested !== __FILE__) {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

ob_start();

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header(
    "Content-Security-Policy: default-src 'self'; "
    . "style-src 'self' https://cdn.jsdelivr.net; "
    . "script-src 'self' https://cdn.jsdelivr.net; "
    . "img-src 'self' data:; font-src 'self' https://cdn.jsdelivr.net; "
    . "form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'"
);

Session::start();
Auth::refresh();
if (Session::isHttps()) {
    header('Strict-Transport-Security: max-age=31536000');
}
// Signed-in pages show private records: keep them out of browser and proxy caches, so the Back
// button on a shared computer shows nothing after signing out. File downloads set their own.
if (Auth::check()) {
    header('Cache-Control: private, no-store');
}

if (is_post()) {
    // When a body exceeds post_max_size PHP silently drops all fields, which would otherwise
    // surface as a confusing CSRF failure.
    if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        abort(413, 'What you sent is larger than the server accepts. Try fewer or smaller files.');
    }
    CSRF::validate();
}

// Pages for later phases (orders, quotations, payments, files, gallery publishing, client history)
// are added here as each is rebuilt for the V1 schema; see docs/STATE.md.
Router::dispatch([
    // Public showcase
    '/' => 'clarity/home.php',
    '/gallery' => 'clarity/gallery.php',
    '/clarity' => 'clarity/gallery.php',
    '/clarity/about' => 'clarity/about.php',
    '/project' => 'clarity/project-detail.php',
    '/media/gallery' => 'media.php',
    // Order desk
    '/pos/catalog' => 'pos/catalog.php',
    '/pos/order' => 'pos/order.php',
    '/pos/order/received' => 'pos/order-received.php',
    '/pos/reviews' => 'pos/reviews.php',
    // Sign-in and client account
    '/account/login' => 'account/login.php',
    '/account/logout' => 'account/logout.php',
    '/account/access-code' => 'account/access-code.php',
    '/account/set-password' => 'account/set-password.php',
    '/account/dashboard' => 'account/dashboard.php',
    '/account/projects' => 'account/projects.php',
    '/account/consent' => 'account/consent.php',
    '/account/quotation' => 'account/quotation.php',
    '/account/payments' => 'account/payments.php',
    '/account/receipt' => 'account/receipt.php',
    '/account/orders' => 'account/orders.php',
    '/account/orders/view' => 'account/order-view.php',
    '/account/brand-assets' => 'account/brand-assets.php',
    '/account/request-download' => 'account/request-download.php',
    '/account/download' => 'account/download.php',
    '/account/review' => 'account/review.php',
    // Studio administration
    '/admin/dashboard' => 'admin/dashboard.php',
    '/admin/accounts' => 'admin/accounts.php',
    '/admin/accounts/new' => 'admin/account-new.php',
    '/admin/access-codes' => 'admin/access-codes.php',
    '/admin/permissions' => 'admin/permissions.php',
    '/admin/projects' => 'admin/projects.php',
    '/admin/projects/edit' => 'admin/project-edit.php',
    '/admin/projects/view' => 'admin/project-view.php',
    '/admin/gallery-categories' => 'admin/gallery-categories.php',
    '/admin/orders' => 'admin/orders.php',
    '/admin/orders/view' => 'admin/order-view.php',
    '/admin/files/download' => 'admin/file-download.php',
    '/admin/payments' => 'admin/payments.php',
    '/admin/payments/receipt' => 'admin/payment-receipt.php',
    '/admin/clients/view' => 'admin/client-view.php',
    '/admin/clients/edit' => 'admin/client-edit.php',
    '/admin/designers/edit' => 'admin/designer-edit.php',
    '/admin/orders/new' => 'admin/order-new.php',
    '/admin/catalog' => 'admin/catalog.php',
    '/admin/notifications' => 'admin/notifications.php',
    '/admin/reviews' => 'admin/reviews.php',
    '/admin/catalog/item' => 'admin/catalog-item.php',
    '/admin/download-requests' => 'admin/download-requests.php',
]);

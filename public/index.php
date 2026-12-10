<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/helpers/functions.php';
require dirname(__DIR__) . '/app/core/Session.php';
require dirname(__DIR__) . '/app/core/CSRF.php';
require dirname(__DIR__) . '/app/core/Auth.php';
require dirname(__DIR__) . '/app/core/Router.php';
require dirname(__DIR__) . '/app/core/Database.php';

$security = require dirname(__DIR__) . '/app/config/security.php';
Session::start($security);

Router::dispatch([
    '/' => 'clarity/gallery.php',
    '/gallery' => 'clarity/gallery.php',
    '/clarity' => 'clarity/gallery.php',
    '/clarity/about' => 'clarity/about.php',
    '/project' => 'clarity/project-detail.php',
    '/pos/catalog' => 'pos/catalog.php',
    '/pos/order' => 'pos/order.php',
    '/pos/reviews' => 'pos/reviews.php',
    '/account/login' => 'account/login.php',
    '/account/otp-login' => 'account/otp-login.php',
    '/account/set-password' => 'account/set-password.php',
    '/account/dashboard' => 'account/dashboard.php',
    '/account/project-history' => 'account/project-history.php',
    '/account/reorder' => 'account/reorder.php',
    '/admin/dashboard' => 'admin/dashboard.php',
    '/admin/otp-manager' => 'admin/otp-manager.php',
    '/admin/designers' => 'admin/designers.php',
    '/admin/permissions' => 'admin/permissions.php',
    '/admin/orders-queue' => 'admin/orders-queue.php',
    '/admin/quotation-manager' => 'admin/quotation-manager.php',
    '/admin/payments' => 'admin/payments.php',
    '/admin/file-requests' => 'admin/file-requests.php',
    '/admin/gallery-publisher' => 'admin/gallery-publisher.php',
]);

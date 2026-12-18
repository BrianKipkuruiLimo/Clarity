<?php
/** @var string $title */
/** @var string $area public|account|admin */
/** @var bool $narrow */
$appName = (string) Config::get('app.name', 'Clarity Media Place');
$currentUser = Auth::user();
$currentPath = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
$navLink = static function (string $href, string $text) use ($currentPath): string {
    $active = $currentPath === $href || ($href !== '/' && str_starts_with($currentPath, $href . '/'));
    return '<li class="nav-item"><a class="nav-link' . ($active ? ' active" aria-current="page' : '') . '" href="' . esc($href) . '">' . esc($text) . '</a></li>';
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title) ?> · <?= esc($appName) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="/assets/css/main.css">
</head>
<body class="area-<?= esc($area) ?>">
<a class="visually-hidden-focusable" href="#main">Skip to content</a>
<nav class="navbar navbar-expand-lg <?= $area === 'admin' ? 'navbar-dark bg-dark' : 'bg-body-tertiary' ?> border-bottom">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="<?= $area === 'admin' ? '/admin/dashboard' : '/' ?>"><?= esc($appName) ?><?= $area === 'admin' ? ' · Studio' : '' ?></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#main-nav" aria-controls="main-nav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="main-nav">
            <ul class="navbar-nav me-auto">
                <?php if ($area === 'admin'): ?>
                    <?= $navLink('/admin/dashboard', 'Dashboard') ?>
                    <?= $navLink('/gallery', 'View site') ?>
                <?php else: ?>
                    <?= $navLink('/gallery', 'Gallery') ?>
                    <?= $navLink('/pos/catalog', 'Services') ?>
                    <?= $navLink('/pos/reviews', 'Reviews') ?>
                    <?= $navLink('/clarity/about', 'About') ?>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav align-items-lg-center gap-lg-2">
                <?php if ($currentUser === null): ?>
                    <li class="nav-item"><a class="btn btn-primary btn-sm" href="/pos/order">Request a quote</a></li>
                    <?= $navLink('/account/login', 'Sign in') ?>
                <?php else: ?>
                    <?php if (Auth::isClient()): ?>
                        <?= $navLink('/account/dashboard', 'My account') ?>
                    <?php elseif (Auth::isStaff() && $area !== 'admin'): ?>
                        <?= $navLink('/admin/dashboard', 'Studio admin') ?>
                    <?php endif; ?>
                    <li class="nav-item">
                        <form method="post" action="/account/logout" class="d-inline">
                            <?= CSRF::field() ?>
                            <button class="btn btn-link nav-link" type="submit">Sign out (<?= esc($currentUser['name']) ?>)</button>
                        </form>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
<main id="main" class="container py-4 py-lg-5<?= $narrow ? ' container-narrow' : '' ?>">
<?php foreach (take_flashes() as $message): ?>
    <div class="alert alert-<?= esc($message['type']) ?>" role="<?= $message['type'] === 'danger' ? 'alert' : 'status' ?>"><?= esc($message['message']) ?></div>
<?php endforeach; ?>

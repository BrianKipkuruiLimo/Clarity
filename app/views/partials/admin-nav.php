<?php
// Section links for the studio area. Each entry: [path, label, visible?]. Visibility mirrors the
// server-side check on the target page; hiding a link is convenience, not access control.
$sections = [
    ['/admin/dashboard', 'Overview', true],
    ['/admin/orders', 'Orders', true],
    ['/admin/payments', 'Payments', true],
    ['/admin/download-requests', 'Download requests', true],
    ['/admin/catalog', 'Catalog', true],
    ['/admin/reviews', 'Reviews', true],
    ['/admin/notifications', 'Notifications', true],
    ['/admin/projects', 'Projects', true],
    ['/admin/gallery-categories', 'Gallery categories', Auth::isSuperAdmin()],
    ['/admin/accounts', 'Accounts', Auth::isSuperAdmin()],
    ['/admin/access-codes', 'Access codes', Auth::isSuperAdmin()],
    ['/admin/permissions', 'Designer permissions', Auth::isSuperAdmin()],
];
$currentPath = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
?>
<nav class="mb-4" aria-label="Studio sections">
    <ul class="nav nav-pills flex-wrap gap-1">
        <?php foreach ($sections as [$path, $text, $visible]): ?>
            <?php if (!$visible) { continue; } ?>
            <?php $active = $currentPath === $path || str_starts_with($currentPath, $path . '/'); ?>
            <li class="nav-item">
                <a class="nav-link<?= $active ? ' active' : '' ?>" href="<?= esc($path) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= esc($text) ?></a>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>

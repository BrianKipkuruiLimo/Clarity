<?php
// Section links for the client account. Each page also checks access on the server.
$sections = [
    ['/account/dashboard', 'Overview'],
    ['/account/orders', 'Orders'],
    ['/account/brand-assets', 'Brand assets'],
    ['/account/payments', 'Payments'],
    ['/account/projects', 'Projects'],
];
$currentPath = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
?>
<nav class="mb-4 d-print-none" aria-label="Account sections">
    <ul class="nav nav-pills flex-wrap gap-1">
        <?php foreach ($sections as [$path, $text]): ?>
            <?php $active = $currentPath === $path || str_starts_with($currentPath, $path . '/'); ?>
            <li class="nav-item"><a class="nav-link<?= $active ? ' active' : '' ?>" href="<?= esc($path) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= esc($text) ?></a></li>
        <?php endforeach; ?>
    </ul>
</nav>

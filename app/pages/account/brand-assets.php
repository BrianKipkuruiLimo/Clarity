<?php

declare(strict_types=1);

Auth::requireClient();

$companyId = (int) Auth::companyId();
$groups = ClientFileService::groupVersions(ClientFileService::brandAssets($companyId, true));
$requests = DownloadRequestService::latestByFile($companyId);

View::start('Brand assets', ['area' => 'account']);
View::partial('account-nav');
?>
<h1 class="h2">Brand assets</h1>
<p class="text-body-secondary">Your logos, colour guides and other brand files kept by the studio. To get a copy, request it and the studio will approve it.</p>
<div class="card"><div class="card-body">
    <?php if ($groups === []): ?><p class="mb-0 text-body-secondary">No brand assets recorded yet.</p><?php endif; ?>
    <?php foreach ($groups as $group): ?>
        <?php View::partial('client-file', ['group' => $group, 'requests' => $requests, 'returnTo' => '/account/brand-assets']); ?>
    <?php endforeach; ?>
</div></div>
<?php View::end(); ?>

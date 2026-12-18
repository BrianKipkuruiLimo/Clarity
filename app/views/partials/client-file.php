<?php
/** @var array $group one entry from ClientFileService::groupVersions() */
/** @var array $requests latest download request per file id */
/** @var string $returnTo page to come back to after requesting */
$file = $group['latest'];
?>
<div class="border-top pt-2 mt-2">
    <div class="d-flex flex-wrap justify-content-between gap-2">
        <div>
            <p class="mb-1"><?= esc((string) ($file['title'] ?? $file['original_name'])) ?>
                <span class="badge text-bg-light border"><?= esc(ClientFileService::categoryLabel($file['category'])) ?></span>
                <?php if ((int) $file['version_no'] > 1): ?><span class="badge text-bg-info">version <?= (int) $file['version_no'] ?></span><?php endif; ?></p>
            <p class="small text-body-secondary mb-0"><?= esc($file['original_name']) ?> · <?= esc(format_bytes((int) $file['size_bytes'])) ?> · <?= esc(format_date($file['created_at'])) ?></p>
            <?php if ($file['note'] !== null): ?><p class="small mb-0"><?= esc($file['note']) ?></p><?php endif; ?>
        </div>
        <div class="text-md-end small">
            <?php View::partial('download-state', ['file' => $file, 'request' => $requests[(int) $file['id']] ?? null, 'returnTo' => $returnTo]); ?>
        </div>
    </div>
    <?php if (count($group['versions']) > 1): ?>
        <details class="small mt-1"><summary>Earlier versions (<?= count($group['versions']) - 1 ?>)</summary>
            <?php foreach (array_slice($group['versions'], 1) as $version): ?>
                <div class="d-flex flex-wrap justify-content-between gap-2 mt-1">
                    <span>Version <?= (int) $version['version_no'] ?>: <?= esc($version['original_name']) ?> · <?= esc(format_date($version['created_at'])) ?></span>
                    <span><?php View::partial('download-state', ['file' => $version, 'request' => $requests[(int) $version['id']] ?? null, 'returnTo' => $returnTo]); ?></span>
                </div>
            <?php endforeach; ?>
        </details>
    <?php endif; ?>
</div>

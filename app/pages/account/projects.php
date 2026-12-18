<?php

declare(strict_types=1);

Auth::requireClient();

$projects = Project::forCompany((int) Auth::companyId());

View::start('My projects', ['area' => 'account']);
View::partial('account-nav');
?>
<h1 class="h2">My projects</h1>
<p class="text-body-secondary">Completed work the studio has recorded for your company. A project is shown in the studio's public gallery only if you give permission, and you can withdraw permission at any time.</p>
<?php if ($projects === []): ?>
    <p>No projects recorded yet.</p>
<?php else: ?>
<div class="list-group">
    <?php foreach ($projects as $project): ?>
        <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h2 class="h6 mb-1"><?= esc($project['title']) ?></h2>
                <p class="small text-body-secondary mb-0">
                    <?php if ($project['gallery_status'] === 'published' && $project['has_consent']): ?>
                        Shown in the public gallery with your permission. <a href="/project?slug=<?= esc(rawurlencode($project['slug'])) ?>">View</a>
                    <?php elseif ($project['has_consent']): ?>
                        You have given permission; the studio has not published it yet.
                    <?php else: ?>
                        Private. Not shown publicly.
                    <?php endif; ?>
                </p>
            </div>
            <a class="btn btn-sm btn-outline-primary" href="/account/consent?project=<?= (int) $project['id'] ?>"><?= $project['has_consent'] ? 'Manage permission' : 'Review and give permission' ?></a>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php View::end(); ?>

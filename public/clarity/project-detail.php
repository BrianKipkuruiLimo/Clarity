<?php
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$project = null;
if ($id) {
    $stmt = Database::connection()->prepare('SELECT id, title, description FROM projects WHERE id = :id AND gallery_published = 1');
    $stmt->execute(['id' => $id]);
    $project = $stmt->fetch();
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Project</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5">
<?php if ($project): ?>
<h1><?= esc($project['title']) ?></h1><p><?= esc((string) $project['description']) ?></p>
<a class="btn btn-primary" href="/pos/order?reference=<?= urlencode((string) $project['id']) ?>">Reference this project</a>
<?php else: ?><h1>Project unavailable</h1><?php endif; ?>
</main></body></html>

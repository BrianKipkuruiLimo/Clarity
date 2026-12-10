<?php
$pdo = Database::connection();
$stmt = $pdo->prepare('SELECT id, title, slug, description FROM projects WHERE gallery_published = 1 ORDER BY gallery_approved_at DESC');
$stmt->execute();
$projects = $stmt->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Creative Gallery</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg bg-light"><div class="container"><a class="navbar-brand" href="/">Clarity Media Place</a></div></nav>
<main class="container py-5">
    <h1>Creative Gallery</h1>
    <div class="row g-4 mt-2">
        <?php foreach ($projects as $project): ?>
        <div class="col-md-4"><article class="card h-100"><div class="card-body">
            <h2 class="h5"><?= esc($project['title']) ?></h2>
            <p><?= esc((string) ($project['description'] ?? '')) ?></p>
            <a class="btn btn-outline-primary" href="/project?id=<?= urlencode((string) $project['id']) ?>">View project</a>
        </div></article></div>
        <?php endforeach; ?>
    </div>
</main>
</body>
</html>

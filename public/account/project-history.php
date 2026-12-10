<?php Auth::requireRole(['client']);
$stmt = Database::connection()->prepare('SELECT id, title, description, created_at FROM projects WHERE company_id = :company_id ORDER BY created_at DESC');
$stmt->execute(['company_id' => Auth::user()['company_id']]);
$projects = $stmt->fetchAll();
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Project History</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Project history</h1>
<?php foreach ($projects as $project): ?><article class="card mb-3"><div class="card-body"><h2 class="h5"><?= esc($project['title']) ?></h2><p><?= esc((string) $project['description']) ?></p></div></article><?php endforeach; ?>
</main></body></html>

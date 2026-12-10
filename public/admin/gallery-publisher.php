<?php Auth::requireRole(['super_admin']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $projectId = filter_var($_POST['project_id'] ?? null, FILTER_VALIDATE_INT);
    $publish = ($_POST['action'] ?? '') === 'publish';
    if ($projectId) {
        $stmt = Database::connection()->prepare(
            'UPDATE projects SET gallery_published = :published, gallery_approved_by = :approved_by, gallery_approved_at = :approved_at, updated_at = UTC_TIMESTAMP() WHERE id = :id'
        );
        $stmt->execute(['published' => $publish ? 1 : 0, 'approved_by' => $publish ? Auth::user()['id'] : null, 'approved_at' => $publish ? gmdate('Y-m-d H:i:s') : null, 'id' => $projectId]);
    }
}
$projects = Database::connection()->query('SELECT id, title, gallery_published FROM projects ORDER BY created_at DESC')->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Gallery Publisher</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Gallery publisher</h1><?php foreach ($projects as $project): ?><form method="post" class="card mb-3"><div class="card-body"><h2 class="h5"><?= esc($project['title']) ?></h2><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>"><input type="hidden" name="project_id" value="<?= (int) $project['id'] ?>"><button class="btn btn-success" name="action" value="publish">Publish</button> <button class="btn btn-outline-danger" name="action" value="unpublish">Unpublish</button></div></form><?php endforeach; ?></main></body></html>

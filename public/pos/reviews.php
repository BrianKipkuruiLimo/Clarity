<?php
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    Auth::requireRole(['client']);
    $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    $comment = trim((string) ($_POST['comment'] ?? ''));
    $projectId = filter_var($_POST['project_id'] ?? null, FILTER_VALIDATE_INT);
    if ($rating === false) {
        $error = 'Choose a rating from 1 to 5.';
    } else {
        $insert = Database::connection()->prepare(
            'INSERT INTO reviews (company_id, project_id, rating, comment, created_by) VALUES (:company_id, :project_id, :rating, :comment, :created_by)'
        );
        $insert->execute([
            'company_id' => Auth::user()['company_id'],
            'project_id' => $projectId ?: null,
            'rating' => $rating,
            'comment' => $comment,
            'created_by' => Auth::user()['id'],
        ]);
        redirect('/pos/reviews');
    }
}
$reviews = Database::connection()->query('SELECT rating, comment, created_at FROM reviews ORDER BY created_at DESC')->fetchAll();
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Reviews</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Reviews</h1>
<?php if ($error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endif; ?>
<?php if (Auth::check()): ?><form method="post" class="mb-4"><input type="hidden" name="_csrf" value="<?= esc(CSRF::token()) ?>">
<label class="form-label" for="rating">Rating</label><select class="form-select mb-3" id="rating" name="rating"><option value="5">5</option><option value="4">4</option><option value="3">3</option><option value="2">2</option><option value="1">1</option></select>
<label class="form-label" for="comment">Comment</label><textarea class="form-control mb-3" id="comment" name="comment"></textarea><button class="btn btn-primary">Submit review</button></form><?php endif; ?>
<?php foreach ($reviews as $review): ?><article class="card mb-3"><div class="card-body"><strong><?= (int) $review['rating'] ?>/5</strong><p><?= esc((string) $review['comment']) ?></p></div></article><?php endforeach; ?>
</main></body></html>

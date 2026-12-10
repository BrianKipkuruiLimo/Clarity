<?php
$stmt = Database::connection()->prepare(
    'SELECT ci.id, ci.name, ci.description, ci.pricing_type, cc.name AS category_name
     FROM catalog_items ci LEFT JOIN catalog_categories cc ON cc.id = ci.category_id
     WHERE ci.active = 1 ORDER BY cc.sort_order, ci.name'
);
$stmt->execute();
$items = $stmt->fetchAll();
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Catalog</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Creative catalog</h1><div class="row g-3">
<?php foreach ($items as $item): ?><div class="col-md-4"><article class="card h-100"><div class="card-body"><h2 class="h5"><?= esc($item['name']) ?></h2><p><?= esc((string) $item['description']) ?></p><span class="badge text-bg-secondary"><?= esc($item['pricing_type']) ?></span></div></article></div><?php endforeach; ?>
</div><a class="btn btn-primary mt-4" href="/pos/order">Submit request</a></main></body></html>

<?php Auth::requireRole(['client']); ?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Client Dashboard</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Client dashboard</h1><p>Welcome, <?= esc(Auth::user()['name']) ?>.</p>
<a class="btn btn-primary" href="/account/project-history">Project history</a> <a class="btn btn-outline-primary" href="/account/reorder">Reorder</a></main></body></html>

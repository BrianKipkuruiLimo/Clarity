<?php
/** @var string|null $detail only set when APP_ENV=local */
// Deliberately standalone: no layout, session or database, because any of those may be what failed.
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Something went wrong</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
</head>
<body>
<main class="container py-5">
    <h1 class="h2">Something went wrong</h1>
    <p class="lead">The page could not be shown. Please try again in a moment. If it keeps happening, contact the studio.</p>
    <a class="btn btn-primary" href="/">Go to the gallery</a>
    <?php if ($detail !== null): ?>
        <pre class="mt-4 p-3 bg-body-tertiary border small"><?= htmlspecialchars($detail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></pre>
    <?php endif; ?>
</main>
</body>
</html>

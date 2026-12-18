<?php

declare(strict_types=1);

// Also the Render health-check path: it must not depend on the database.
View::start('About');
?>
<h1 class="h2">About <?= esc((string) Config::get('app.name')) ?></h1>
<p class="lead">We design brands, graphics, artwork and print, and keep every client's project history safe for the next job.</p>
<?php View::end(); ?>

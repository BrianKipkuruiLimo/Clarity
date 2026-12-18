<?php
/** @var int $status */
/** @var string $title */
/** @var string $message */
View::start($title, ['narrow' => true]);
?>
<h1 class="h2"><?= esc($title) ?></h1>
<p class="lead"><?= esc($message !== '' ? $message : 'The request could not be completed.') ?></p>
<a class="btn btn-primary" href="/">Go to the gallery</a>
<?php View::end(); ?>

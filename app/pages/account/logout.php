<?php

declare(strict_types=1);

// POST only (CSRF-checked in public/index.php) so a link on another site cannot sign people out.
require_post();
Auth::logout();
Session::start();
flash('success', 'You have been signed out.');
redirect('/account/login');

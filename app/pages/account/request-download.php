<?php

declare(strict_types=1);

Auth::requireClient();
require_post();

$returnTo = safe_local_path(post_string('return_to'), '/account/orders');
if (!str_starts_with($returnTo, '/account/')) {
    $returnTo = '/account/orders';
}
try {
    DownloadRequestService::request((int) post_id('file_id'), (int) Auth::companyId(), $_POST['reason'] ?? null, (int) Auth::id());
    flash('success', 'Request sent. The studio will review it; when approved you can download the file here.');
} catch (ValidationException $exception) {
    flash('danger', $exception->getMessage());
}
redirect($returnTo);

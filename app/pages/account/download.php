<?php

declare(strict_types=1);

// Downloads only through an approved request (D-005, D-040); each one is counted.
Auth::requireClient();

$requestId = query_id('request');
$file = $requestId === null ? null : DownloadRequestService::consume($requestId, (int) Auth::companyId(), (int) Auth::id());
if ($file === null) {
    abort(404, 'This download is not available. It may have expired or been used up; you can request the file again.');
}
FileStorage::send($file['storage_path'], $file['original_name'], $file['mime_type']);

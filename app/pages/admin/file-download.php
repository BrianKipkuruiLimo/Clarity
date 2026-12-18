<?php

declare(strict_types=1);

// Staff download of any stored client file. All designers may view all company work (D-036).
// Clients do not download from here: historical downloads go through requests (Phase 7).
Auth::requireStaff();

$fileId = query_id('id');
$file = $fileId === null ? null : Database::fetchOne(
    'SELECT id, company_id, order_id, category, original_name, storage_path, mime_type FROM files WHERE id = :id AND deleted_at IS NULL',
    ['id' => $fileId]
);
if ($file === null) {
    abort(404, 'That file could not be found.');
}
AuditLog::record('file.downloaded', 'file', (int) $file['id'], ['by' => 'staff']);
FileStorage::send($file['storage_path'], $file['original_name'], $file['mime_type']);

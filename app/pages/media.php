<?php

declare(strict_types=1);

// Serves gallery images from private storage. There is no public URL for any stored file:
// an image is shown to everyone only while its project is published with active consent,
// and otherwise only to studio staff or the client company that owns it.
$fileId = query_id('id');
$image = $fileId === null ? null : Database::fetchOne(
    "SELECT f.id, f.company_id, f.storage_path, f.mime_type, f.original_name, pi.project_id
     FROM files f JOIN project_images pi ON pi.file_id = f.id
     WHERE f.id = :id AND f.category = 'gallery_image' AND f.deleted_at IS NULL",
    ['id' => $fileId]
);
if ($image === null) {
    abort(404, 'Image not found.');
}

$isPublic = Project::isPublic((int) $image['project_id']);
$isAllowed = $isPublic
    || Auth::isStaff()
    || (Auth::isClient() && (int) Auth::companyId() === (int) $image['company_id']);
if (!$isAllowed) {
    // 404 rather than 403 so the response does not confirm that a private image exists.
    abort(404, 'Image not found.');
}

// A neutral name, so the client's original file name is never exposed publicly.
$extension = strtolower(pathinfo($image['storage_path'], PATHINFO_EXTENSION));
FileStorage::send($image['storage_path'], 'image-' . (int) $image['id'] . '.' . $extension, $image['mime_type'], true, $isPublic);

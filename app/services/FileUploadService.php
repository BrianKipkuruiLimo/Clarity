<?php

declare(strict_types=1);

final class FileUploadService
{
    private const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/svg+xml',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/zip',
    ];

    private const ALLOWED_EXTENSIONS = [
        'pdf', 'jpg', 'jpeg', 'png', 'svg', 'docx', 'xlsx', 'zip',
    ];

    public static function store(array $file, string $directory, int $ownerId): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload failed.');
        }
        if (($file['size'] ?? 0) > 100 * 1024 * 1024) {
            throw new RuntimeException('File exceeds the 100 MB limit.');
        }

        $temporaryPath = (string) ($file['tmp_name'] ?? '');
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($temporaryPath);
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

        if (!is_string($mimeType) || !in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw new RuntimeException('File type is not allowed.');
        }
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new RuntimeException('File extension is not allowed.');
        }

        $root = dirname(__DIR__, 2) . '/storage/private';
        $targetDirectory = $root . '/' . trim($directory, '/');
        if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0700, true) && !is_dir($targetDirectory)) {
            throw new RuntimeException('Unable to prepare private storage.');
        }

        $safeName = bin2hex(random_bytes(16)) . '.' . $extension;
        $targetPath = $targetDirectory . '/' . $safeName;
        if (!move_uploaded_file($temporaryPath, $targetPath)) {
            throw new RuntimeException('Unable to store upload.');
        }
        chmod($targetPath, 0600);

        return [
            'original_name' => basename((string) $file['name']),
            'storage_name' => $safeName,
            'storage_path' => $targetPath,
            'mime_type' => $mimeType,
            'file_size' => (int) $file['size'],
            'uploaded_by' => $ownerId,
        ];
    }
}

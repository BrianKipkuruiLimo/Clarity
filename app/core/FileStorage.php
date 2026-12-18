<?php

declare(strict_types=1);

/**
 * Private file storage outside the web root (D-032).
 *
 * Files are saved under <storage_root>/<category>/<yyyy>/<mm>/<random>.<ext>. Only that relative
 * path is stored in the database, and it is re-validated against a strict pattern before any disk
 * access, so a tampered database value cannot reach other files.
 * Callers are responsible for authorization before calling send().
 */
final class FileStorage
{
    private const PATH_PATTERN = '#^[a-z_]+/\d{4}/\d{2}/[a-f0-9]{32}\.[a-z0-9]{2,5}$#';
    private const INLINE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Validate and store one uploaded file.
     *
     * @param array{name?: mixed, tmp_name?: mixed, error?: mixed, size?: mixed} $upload one entry from $_FILES
     * @return array{original_name: string, storage_path: string, mime_type: string, size_bytes: int, sha256: string}
     * @throws UploadException when the file is refused (message is safe to show)
     */
    public static function store(array $upload, string $category, string $policyName): array
    {
        if (preg_match('/^[a-z_]+$/', $category) !== 1) {
            throw new InvalidArgumentException('Invalid storage category.');
        }
        $policy = self::policy($policyName);

        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new UploadException(self::uploadErrorMessage($error, $policy));
        }
        $temporaryPath = (string) ($upload['tmp_name'] ?? '');
        if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
            throw new UploadException('The upload could not be read. Please try again.');
        }

        $size = (int) filesize($temporaryPath);
        if ($size === 0) {
            throw new UploadException('The file is empty.');
        }
        if ($size > $policy['max_bytes']) {
            throw new UploadException('The file is larger than the ' . format_bytes($policy['max_bytes']) . ' limit.');
        }

        $originalName = self::cleanOriginalName((string) ($upload['name'] ?? ''));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, $policy['extensions'], true)) {
            throw new UploadException('This type of file is not accepted. Allowed types: ' . self::allowedList($policyName) . '.');
        }

        $mimeType = (string) (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        $allowedMimeTypes = Config::get('files.mime_map.' . $extension, []);
        if (!in_array($mimeType, $allowedMimeTypes, true)) {
            throw new UploadException('The contents of "' . $originalName . '" do not match a .' . $extension . ' file.');
        }

        $relativePath = sprintf('%s/%s/%s.%s', $category, gmdate('Y/m'), bin2hex(random_bytes(16)), $extension);
        $absolutePath = self::root() . '/' . $relativePath;
        $directory = dirname($absolutePath);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create private storage directory.');
        }
        if (!move_uploaded_file($temporaryPath, $absolutePath)) {
            throw new RuntimeException('Unable to move uploaded file into private storage.');
        }
        chmod($absolutePath, 0640);

        return [
            'original_name' => $originalName,
            'storage_path' => $relativePath,
            'mime_type' => $mimeType,
            'size_bytes' => $size,
            'sha256' => (string) hash_file('sha256', $absolutePath),
        ];
    }

    /**
     * Turn a multi-file input ($_FILES['files'] with name="files[]") into a list of single uploads,
     * skipping empty slots. Throws if more files than the policy allows were sent.
     *
     * @return list<array{name: mixed, tmp_name: mixed, error: mixed, size: mixed}>
     */
    public static function uploadsFrom(?array $field, string $policyName): array
    {
        if ($field === null || !isset($field['name'])) {
            return [];
        }
        $uploads = [];
        if (is_array($field['name'])) {
            foreach (array_keys($field['name']) as $index) {
                $uploads[] = [
                    'name' => $field['name'][$index] ?? '',
                    'tmp_name' => $field['tmp_name'][$index] ?? '',
                    'error' => $field['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $field['size'][$index] ?? 0,
                ];
            }
        } else {
            $uploads[] = $field;
        }
        $uploads = array_values(array_filter($uploads, static fn (array $upload): bool => (int) $upload['error'] !== UPLOAD_ERR_NO_FILE));

        $maxFiles = self::policy($policyName)['max_files'];
        if (count($uploads) > $maxFiles) {
            throw new UploadException('Please upload at most ' . $maxFiles . ' files at a time.');
        }
        return $uploads;
    }

    /** Remove a stored file whose database record could not be saved. */
    public static function discard(string $relativePath): void
    {
        $path = self::absolutePath($relativePath);
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Stream a stored file to the browser and end the request.
     * Everything is sent as a download except raster images explicitly requested inline.
     */
    public static function send(string $relativePath, string $downloadName, string $mimeType, bool $inline = false, bool $publicCache = false): never
    {
        $path = self::absolutePath($relativePath);
        if (!is_file($path)) {
            error_log('Stored file missing: ' . $relativePath);
            abort(404, 'This file is missing from storage. Please tell the studio.');
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $showInline = $inline && in_array($mimeType, self::INLINE_TYPES, true);
        $asciiName = preg_replace('/[^A-Za-z0-9._ -]+/u', '_', $downloadName) ?: 'download';

        header('Content-Type: ' . ($showInline ? $mimeType : 'application/octet-stream'));
        header('Content-Length: ' . (string) filesize($path));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: ' . ($publicCache ? 'public, max-age=300' : 'private, no-store'));
        header(sprintf(
            'Content-Disposition: %s; filename="%s"; filename*=UTF-8\'\'%s',
            $showInline ? 'inline' : 'attachment',
            $asciiName,
            rawurlencode($downloadName)
        ));
        readfile($path);
        exit;
    }

    /** Comma-separated list of extensions a policy accepts, for form hints. */
    public static function allowedList(string $policyName): string
    {
        return strtoupper(implode(', ', array_diff(self::policy($policyName)['extensions'], ['jpeg'])));
    }

    /** Value for an <input type="file" accept="..."> attribute. */
    public static function acceptAttribute(string $policyName): string
    {
        return implode(',', array_map(static fn (string $extension): string => '.' . $extension, self::policy($policyName)['extensions']));
    }

    public static function maxBytes(string $policyName): int
    {
        return self::policy($policyName)['max_bytes'];
    }

    private static function absolutePath(string $relativePath): string
    {
        if (preg_match(self::PATH_PATTERN, $relativePath) !== 1) {
            throw new RuntimeException('Refusing to access an invalid storage path.');
        }
        return self::root() . '/' . $relativePath;
    }

    private static function root(): string
    {
        $configured = rtrim((string) Config::get('files.storage_root'), '/');
        if (!is_dir($configured) && !mkdir($configured, 0750, true) && !is_dir($configured)) {
            throw new RuntimeException('Private storage root does not exist and cannot be created.');
        }
        $root = (string) realpath($configured);
        $publicRoot = (string) realpath(APP_ROOT . '/public');
        if ($root === '' || str_starts_with($root . '/', $publicRoot . '/')) {
            throw new RuntimeException('Private storage must be outside the public web root.');
        }
        return $root;
    }

    /** @return array{max_bytes: int, max_files: int, extensions: list<string>} */
    private static function policy(string $policyName): array
    {
        $policy = Config::get('files.policies.' . $policyName);
        if (!is_array($policy)) {
            throw new InvalidArgumentException('Unknown upload policy: ' . $policyName);
        }
        return $policy;
    }

    private static function cleanOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);
        if ($name === '' || !is_valid_utf8($name)) {
            return 'file';
        }
        return text_truncate($name, 200);
    }

    private static function uploadErrorMessage(int $error, array $policy): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is larger than the ' . format_bytes($policy['max_bytes']) . ' limit.',
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Choose a file to upload.',
            default => 'The server could not accept the upload. Please try again later.',
        };
    }
}

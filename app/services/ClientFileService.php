<?php

declare(strict_types=1);

/**
 * Staff uploads to a client's record (drafts, final artwork, print files, brand assets) and the
 * client-facing view of them. Every upload is a new immutable version (D-040); a replacement
 * points at the first version of the file through version_of_id.
 */
final class ClientFileService
{
    public const ORDER_CATEGORIES = [
        'draft' => 'Draft for review',
        'final_artwork' => 'Final artwork',
        'print_file' => 'Print-ready file',
    ];

    /** Categories a client may see in their history (if marked client-visible). */
    public const CLIENT_CATEGORIES = ['brand_asset', 'brief', 'reference', 'draft', 'final_artwork', 'print_file'];

    public const CATEGORY_LABELS = [
        'brand_asset' => 'Brand asset',
        'brief' => 'Brief',
        'reference' => 'Reference material',
        'draft' => 'Draft',
        'final_artwork' => 'Final artwork',
        'print_file' => 'Print file',
        'payment_proof' => 'Payment proof',
        'acceptance_evidence' => 'Quotation decision evidence',
        'consent_evidence' => 'Consent evidence',
        'gallery_image' => 'Gallery image',
    ];

    /**
     * Upload a file to an order (draft, final artwork, print file) or to the company as a brand
     * asset ($orderId null). Optionally as a new version of an existing file.
     *
     * @throws ValidationException|UploadException
     */
    public static function upload(int $companyId, ?int $orderId, array $input, ?array $upload, int $actorId): int
    {
        $errors = [];
        $category = $orderId === null ? 'brand_asset' : Validators::oneOf($input['category'] ?? null, array_keys(self::ORDER_CATEGORIES));
        if ($category === null) {
            $errors['category'] = 'Choose what kind of file this is.';
        }
        $replaces = null;
        if (($input['version_of'] ?? '') !== '') {
            $replacesId = Validators::positiveInt($input['version_of']);
            $replaces = $replacesId === null ? null : Database::fetchOne(
                'SELECT id, version_of_id, category, title, client_visible FROM files
                 WHERE id = :id AND company_id = :company_id AND deleted_at IS NULL AND ' . ($orderId === null ? 'order_id IS NULL' : 'order_id = :order_id'),
                ['id' => $replacesId, 'company_id' => $companyId] + ($orderId === null ? [] : ['order_id' => $orderId])
            );
            if ($replaces === null) {
                $errors['version_of'] = 'Choose a file from this record to replace.';
            } elseif ($replaces['category'] !== $category) {
                $errors['version_of'] = 'A new version must be the same kind of file as the one it replaces.';
            }
        }
        $title = Validators::optionalText($input['title'] ?? null, 255);
        if ($title === false) {
            $errors['title'] = 'The title can be up to 255 characters.';
        }
        if (($title === null || $title === false) && $replaces === null) {
            $errors['title'] = 'Give the file a title, e.g. "Logo concepts, round 1" or "Primary logo".';
        }
        $note = Validators::optionalText($input['note'] ?? null, 1000);
        if ($note === false) {
            $errors['note'] = 'The note can be up to 1,000 characters.';
        }
        if ($upload === null || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $errors['file'] = 'Choose a file to upload.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $stored = FileStorage::store($upload, $orderId === null ? 'brand' : 'orders', 'staff');
        try {
            return Database::transaction(static function () use ($companyId, $orderId, $category, $replaces, $title, $note, $stored, $input, $actorId): int {
                $rootId = null;
                $versionNo = 1;
                if ($replaces !== null) {
                    $rootId = (int) ($replaces['version_of_id'] ?? $replaces['id']);
                    // Lock the version chain so two uploads at once cannot take the same number.
                    Database::fetchAll('SELECT id FROM files WHERE id = :root OR version_of_id = :root2 FOR UPDATE', ['root' => $rootId, 'root2' => $rootId]);
                    $versionNo = 1 + (int) Database::fetchValue(
                        'SELECT MAX(version_no) FROM files WHERE id = :root OR version_of_id = :root2', ['root' => $rootId, 'root2' => $rootId]
                    );
                }
                $fileId = Database::insert(
                    'INSERT INTO files (company_id, order_id, category, title, version_of_id, version_no, original_name, storage_path, mime_type, size_bytes, sha256, client_visible, note, uploaded_by)
                     VALUES (:company_id, :order_id, :category, :title, :version_of_id, :version_no, :original_name, :storage_path, :mime_type, :size_bytes, :sha256, :client_visible, :note, :uploaded_by)',
                    ['company_id' => $companyId, 'order_id' => $orderId, 'category' => $category,
                     'title' => $title ?: ($replaces['title'] ?? null), 'version_of_id' => $rootId, 'version_no' => $versionNo,
                     'client_visible' => ($input['client_visible'] ?? '') === '1' ? 1 : 0, 'note' => $note, 'uploaded_by' => $actorId] + $stored
                );
                AuditLog::record('file.uploaded', 'file', $fileId, ['category' => $category, 'order_id' => $orderId, 'version_no' => $versionNo], $actorId);
                return $fileId;
            });
        } catch (Throwable $exception) {
            FileStorage::discard($stored['storage_path']);
            throw $exception;
        }
    }

    /** Super Administrator only (D-040): hide a file from every list. The stored file is kept. */
    public static function softDelete(int $fileId, int $companyId, mixed $reason, int $actorId): void
    {
        $reasonText = Validators::text($reason, 255);
        if ($reasonText === null) {
            throw ValidationException::single('delete_reason', 'Give a reason for removing the file.');
        }
        $changed = Database::execute(
            'UPDATE files SET deleted_at = UTC_TIMESTAMP(), deleted_by = :actor, delete_reason = :reason
             WHERE id = :id AND company_id = :company_id AND deleted_at IS NULL',
            ['actor' => $actorId, 'reason' => $reasonText, 'id' => $fileId, 'company_id' => $companyId]
        );
        if ($changed === 0) {
            throw ValidationException::single('', 'That file could not be removed (it may already be removed).');
        }
        // Pending requests for a removed file can no longer be fulfilled.
        Database::execute(
            "UPDATE download_requests SET status = 'rejected', reviewed_by = :actor, reviewed_at = UTC_TIMESTAMP(), review_note = 'File removed by the studio'
             WHERE file_id = :id AND status = 'pending'",
            ['actor' => $actorId, 'id' => $fileId]
        );
        AuditLog::record('file.deleted', 'file', $fileId, ['reason' => $reasonText], $actorId);
    }

    /** Brand assets (company-level files). */
    public static function brandAssets(int $companyId, bool $clientView): array
    {
        return self::listFiles('f.company_id = :company_id AND f.order_id IS NULL AND f.category = \'brand_asset\'', ['company_id' => $companyId], $clientView);
    }

    /** Files on an order, for staff or (client-visible only) for the client. */
    public static function orderFiles(int $orderId, bool $clientView): array
    {
        return self::listFiles('f.order_id = :order_id', ['order_id' => $orderId], $clientView);
    }

    /**
     * Group a flat file list into version chains, newest version first within each chain.
     *
     * @return list<array{latest: array, versions: list<array>}>
     */
    public static function groupVersions(array $files): array
    {
        $chains = [];
        foreach ($files as $file) {
            $chains[(int) ($file['version_of_id'] ?? $file['id'])][] = $file;
        }
        $grouped = [];
        foreach ($chains as $versions) {
            usort($versions, static fn (array $a, array $b): int => (int) $b['version_no'] <=> (int) $a['version_no']);
            $grouped[] = ['latest' => $versions[0], 'versions' => $versions];
        }
        usort($grouped, static fn (array $a, array $b): int => strcmp((string) $b['latest']['created_at'], (string) $a['latest']['created_at']));
        return $grouped;
    }

    public static function categoryLabel(string $category): string
    {
        return self::CATEGORY_LABELS[$category] ?? label($category);
    }

    private static function listFiles(string $where, array $parameters, bool $clientView): array
    {
        $clientFilter = $clientView
            ? " AND f.client_visible = TRUE AND f.category IN ('" . implode("','", self::CLIENT_CATEGORIES) . "')"
            : '';
        return Database::fetchAll(
            "SELECT f.id, f.order_id, f.category, f.title, f.version_of_id, f.version_no, f.original_name, f.mime_type, f.size_bytes,
                    f.client_visible, f.note, f.created_at, u.name AS uploaded_by_name, u.role AS uploaded_by_role
             FROM files f LEFT JOIN users u ON u.id = f.uploaded_by
             WHERE {$where} AND f.deleted_at IS NULL{$clientFilter}
             ORDER BY f.created_at, f.id",
            $parameters
        );
    }
}

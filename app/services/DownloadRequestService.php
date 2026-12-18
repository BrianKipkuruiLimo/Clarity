<?php

declare(strict_types=1);

/**
 * Historical file downloads go through the studio (D-005, D-040): the client asks, staff with
 * review_download_requests (or the Super Administrator) approve or reject, and an approved
 * request allows a limited number of downloads for a limited time, or is marked as sent
 * off-platform. Every step is kept.
 */
final class DownloadRequestService
{
    public const MAX_DOWNLOADS = 3;
    public const VALID_DAYS = 7;

    /** @throws ValidationException */
    public static function request(int $fileId, int $companyId, mixed $reason, int $clientUserId): int
    {
        $reasonText = Validators::optionalText($reason, 1000);
        if ($reasonText === false) {
            throw ValidationException::single('reason', 'The reason can be up to 1,000 characters.');
        }
        return Database::transaction(static function () use ($fileId, $companyId, $reasonText, $clientUserId): int {
            $file = Database::fetchOne(
                "SELECT id FROM files WHERE id = :id AND company_id = :company_id AND deleted_at IS NULL AND client_visible = TRUE
                   AND category IN ('" . implode("','", ClientFileService::CLIENT_CATEGORIES) . "') FOR UPDATE",
                ['id' => $fileId, 'company_id' => $companyId]
            );
            if ($file === null) {
                throw ValidationException::single('', 'That file is not available.');
            }
            if (self::usableRequest($fileId, $companyId) !== null) {
                throw ValidationException::single('', 'You can already download this file.');
            }
            if (Database::fetchValue("SELECT 1 FROM download_requests WHERE file_id = :id AND company_id = :company_id AND status = 'pending'",
                ['id' => $fileId, 'company_id' => $companyId])) {
                throw ValidationException::single('', 'You have already asked for this file. The studio will review your request.');
            }
            $requestId = Database::insert(
                'INSERT INTO download_requests (file_id, company_id, requested_by, reason, max_downloads) VALUES (:file_id, :company_id, :user_id, :reason, :max)',
                ['file_id' => $fileId, 'company_id' => $companyId, 'user_id' => $clientUserId, 'reason' => $reasonText, 'max' => self::MAX_DOWNLOADS]
            );
            AuditLog::record('download_request.created', 'download_request', $requestId, ['file_id' => $fileId], $clientUserId);
            return $requestId;
        });
    }

    /**
     * @param string $decision approve_download | sent_off_platform | reject
     * @throws ValidationException
     */
    public static function review(int $requestId, string $decision, mixed $note, int $actorId): void
    {
        if (!in_array($decision, ['approve_download', 'sent_off_platform', 'reject'], true)) {
            throw ValidationException::single('', 'Choose a decision.');
        }
        $noteText = $decision === 'reject' ? Validators::text($note, 1000) : Validators::optionalText($note, 1000);
        if ($noteText === null && $decision === 'reject') {
            throw ValidationException::single('review_note', 'Tell the client why the request was declined.');
        }
        if ($noteText === false) {
            throw ValidationException::single('review_note', 'The note can be up to 1,000 characters.');
        }
        Database::transaction(static function () use ($requestId, $decision, $noteText, $actorId): void {
            $request = Database::fetchOne(
                'SELECT r.id, r.status, f.deleted_at FROM download_requests r JOIN files f ON f.id = r.file_id WHERE r.id = :id FOR UPDATE',
                ['id' => $requestId]
            );
            if ($request === null || $request['status'] !== 'pending') {
                throw ValidationException::single('', 'This request has already been reviewed.');
            }
            if ($request['deleted_at'] !== null && $decision !== 'reject') {
                throw ValidationException::single('', 'The file has been removed, so the request can only be declined.');
            }
            $approved = $decision !== 'reject';
            Database::execute(
                'UPDATE download_requests SET status = :status, reviewed_by = :actor, reviewed_at = UTC_TIMESTAMP(), review_note = :note,
                        delivery_method = :method, download_expires_at = :expires
                 WHERE id = :id',
                ['status' => $approved ? 'approved' : 'rejected', 'actor' => $actorId, 'note' => $noteText ?: null,
                 'method' => match ($decision) { 'approve_download' => 'portal_download', 'sent_off_platform' => 'sent_off_platform', default => null },
                 'expires' => $decision === 'approve_download' ? gmdate('Y-m-d H:i:s', time() + self::VALID_DAYS * 86400) : null,
                 'id' => $requestId]
            );
            AuditLog::record('download_request.' . ($approved ? 'approved' : 'rejected'), 'download_request', $requestId, ['decision' => $decision], $actorId);
            NotificationService::downloadReviewed($requestId);
        });
    }

    /**
     * Count one download against an approved request and return the file to send, or null when
     * the request is not usable (wrong company, not approved, expired, or used up). The count is
     * taken in a single conditional UPDATE, so parallel clicks cannot exceed the limit.
     */
    public static function consume(int $requestId, int $companyId, int $clientUserId): ?array
    {
        $changed = Database::execute(
            "UPDATE download_requests r JOIN files f ON f.id = r.file_id
             SET r.download_count = r.download_count + 1, r.last_downloaded_at = UTC_TIMESTAMP()
             WHERE r.id = :id AND r.company_id = :company_id AND r.status = 'approved' AND r.delivery_method = 'portal_download'
               AND r.download_expires_at > UTC_TIMESTAMP() AND r.download_count < r.max_downloads AND f.deleted_at IS NULL",
            ['id' => $requestId, 'company_id' => $companyId]
        );
        if ($changed === 0) {
            return null;
        }
        $file = Database::fetchOne(
            'SELECT f.id, f.storage_path, f.original_name, f.mime_type FROM download_requests r JOIN files f ON f.id = r.file_id WHERE r.id = :id',
            ['id' => $requestId]
        );
        AuditLog::record('file.downloaded', 'file', (int) $file['id'], ['by' => 'client', 'download_request_id' => $requestId], $clientUserId);
        return $file;
    }

    /** An approved, unexpired, not used-up portal download for this file, or null. */
    public static function usableRequest(int $fileId, int $companyId): ?array
    {
        return Database::fetchOne(
            "SELECT * FROM download_requests WHERE file_id = :id AND company_id = :company_id AND status = 'approved'
               AND delivery_method = 'portal_download' AND download_expires_at > UTC_TIMESTAMP() AND download_count < max_downloads
             ORDER BY id DESC LIMIT 1",
            ['id' => $fileId, 'company_id' => $companyId]
        );
    }

    /** Latest request per file for a company, keyed by file id (for showing state next to each file). */
    public static function latestByFile(int $companyId): array
    {
        $rows = Database::fetchAll(
            'SELECT r.* FROM download_requests r
             JOIN (SELECT file_id, MAX(id) AS id FROM download_requests WHERE company_id = :company_id GROUP BY file_id) latest ON latest.id = r.id',
            ['company_id' => $companyId]
        );
        $byFile = [];
        foreach ($rows as $row) {
            $byFile[(int) $row['file_id']] = $row;
        }
        return $byFile;
    }

    public static function adminList(?string $status): array
    {
        return Database::fetchAll(
            'SELECT r.*, f.title AS file_title, f.original_name, f.category, f.order_id, f.version_no, f.deleted_at AS file_deleted_at,
                    c.name AS company_name, u.name AS requested_by_name, rv.name AS reviewed_by_name
             FROM download_requests r
             JOIN files f ON f.id = r.file_id
             JOIN companies c ON c.id = r.company_id
             JOIN users u ON u.id = r.requested_by
             LEFT JOIN users rv ON rv.id = r.reviewed_by '
            . ($status !== null ? 'WHERE r.status = :status ' : '')
            . 'ORDER BY r.status = \'pending\' DESC, r.created_at DESC LIMIT 300',
            $status !== null ? ['status' => $status] : []
        );
    }
}

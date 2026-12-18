<?php

declare(strict_types=1);

/**
 * Client permission to show a project in the public gallery (D-041).
 * Consent rows are never edited after the fact except to record a withdrawal, so the history of
 * what was agreed, by whom and when is preserved.
 */
final class ConsentService
{
    public const CHANNELS = ['whatsapp', 'phone', 'email', 'in_person', 'other'];

    /** The exact consent sentence for a project, with or without the company name. */
    public static function wording(bool $showCompanyName): string
    {
        $studio = Company::studio();
        return strtr((string) Config::get('consent.text'), [
            '{studio}' => $studio['name'] ?? (string) Config::get('app.name'),
            '{company_clause}' => (string) Config::get($showCompanyName ? 'consent.with_company_name' : 'consent.without_company_name'),
        ]);
    }

    /**
     * The client agrees in their own account. Must be called for a project owned by the signed-in
     * client's company; the caller checks ownership, and the composite foreign key enforces it again.
     *
     * @throws ValidationException
     */
    public static function grantByClient(int $projectId, int $companyId, bool $showCompanyName, bool $agreed, int $clientUserId): int
    {
        if (!$agreed) {
            throw ValidationException::single('agree', 'Tick the box to confirm you give permission.');
        }
        return self::insert($projectId, $companyId, $showCompanyName, 'client_portal', null, null, null, $clientUserId, client_ip() ?: null);
    }

    /**
     * Staff record consent the client gave off-platform (WhatsApp, phone, email, in person).
     * Super Administrator only (D-036).
     *
     * @throws ValidationException|UploadException
     */
    public static function recordByStaff(int $projectId, array $input, ?array $evidenceUpload, int $actorId): int
    {
        $project = Project::find($projectId);
        if ($project === null) {
            throw ValidationException::single('', 'This project no longer exists.');
        }
        $errors = [];
        $channel = Validators::oneOf($input['channel'] ?? null, self::CHANNELS);
        if ($channel === null) {
            $errors['channel'] = 'Choose how the client gave consent.';
        }
        $note = Validators::text($input['note'] ?? null, 500);
        if ($note === null) {
            $errors['note'] = 'Note who agreed and when, e.g. "Amina confirmed on WhatsApp, 12 Dec" (up to 500 characters).';
        }
        if (($input['confirm'] ?? '') !== '1') {
            $errors['confirm'] = 'Confirm the client agreed to this exact wording.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $stored = null;
        if ($evidenceUpload !== null && (int) ($evidenceUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $stored = FileStorage::store($evidenceUpload, 'consent', 'staff');
        }
        try {
            return Database::transaction(static function () use ($project, $input, $channel, $note, $stored, $actorId): int {
                $evidenceId = null;
                if ($stored !== null) {
                    $evidenceId = Database::insert(
                        "INSERT INTO files (company_id, project_id, category, title, original_name, storage_path, mime_type, size_bytes, sha256, client_visible, uploaded_by)
                         VALUES (:company_id, :project_id, 'consent_evidence', 'Gallery consent evidence', :original_name, :storage_path, :mime_type, :size_bytes, :sha256, FALSE, :uploaded_by)",
                        ['company_id' => $project['company_id'], 'project_id' => $project['id'], 'uploaded_by' => $actorId] + $stored
                    );
                }
                return self::insert((int) $project['id'], (int) $project['company_id'], ($input['show_company_name'] ?? '') === '1',
                    'staff_recorded', $channel, $evidenceId, $note, $actorId, null);
            });
        } catch (Throwable $exception) {
            if ($stored !== null) {
                FileStorage::discard($stored['storage_path']);
            }
            throw $exception;
        }
    }

    /**
     * Withdraw the active consent. The project leaves the gallery in the same transaction,
     * so it is never publicly visible without consent.
     *
     * @throws ValidationException
     */
    public static function withdraw(int $projectId, ?int $companyId, mixed $note, int $actorId): void
    {
        $noteText = Validators::optionalText($note, 500);
        if ($noteText === false) {
            throw ValidationException::single('note', 'The note can be up to 500 characters.');
        }
        Database::transaction(static function () use ($projectId, $companyId, $noteText, $actorId): void {
            Database::fetchOne('SELECT id FROM projects WHERE id = :id FOR UPDATE', ['id' => $projectId]);
            $consent = Database::fetchOne(
                'SELECT id, company_id FROM gallery_consents WHERE project_id = :id AND withdrawn_at IS NULL FOR UPDATE',
                ['id' => $projectId]
            );
            if ($consent === null || ($companyId !== null && (int) $consent['company_id'] !== $companyId)) {
                throw ValidationException::single('', 'There is no active consent to withdraw.');
            }
            Database::execute(
                'UPDATE gallery_consents SET withdrawn_at = UTC_TIMESTAMP(), withdrawn_by = :actor, withdrawal_note = :note WHERE id = :id',
                ['actor' => $actorId, 'note' => $noteText, 'id' => $consent['id']]
            );
            AuditLog::record('consent.withdrawn', 'gallery_consent', (int) $consent['id'], ['project_id' => $projectId]);
            ProjectService::unpublish($projectId, 'consent withdrawn', $actorId);
        });
    }

    private static function insert(int $projectId, int $companyId, bool $showCompanyName, string $method, ?string $channel,
        ?int $evidenceFileId, ?string $note, int $grantedBy, ?string $ip): int
    {
        try {
            $consentId = Database::insert(
                'INSERT INTO gallery_consents (project_id, company_id, wording_version, wording_text, show_company_name, method, channel,
                                               evidence_file_id, note, granted_by, ip_address)
                 VALUES (:project_id, :company_id, :version, :text, :show_name, :method, :channel, :evidence, :note, :granted_by, :ip)',
                [
                    'project_id' => $projectId, 'company_id' => $companyId,
                    'version' => (string) Config::get('consent.version'), 'text' => self::wording($showCompanyName),
                    'show_name' => $showCompanyName ? 1 : 0, 'method' => $method, 'channel' => $channel,
                    'evidence' => $evidenceFileId, 'note' => $note, 'granted_by' => $grantedBy, 'ip' => $ip,
                ]
            );
        } catch (PDOException $exception) {
            // 1062: the one-active-consent unique key. 1452: project/company pair does not match.
            $code = (int) ($exception->errorInfo[1] ?? 0);
            if ($code === 1062) {
                throw ValidationException::single('', 'Consent is already recorded for this project. Withdraw it first to record new terms.');
            }
            if ($code === 1452) {
                throw ValidationException::single('', 'This project does not belong to that client.');
            }
            throw $exception;
        }
        AuditLog::record('consent.granted', 'gallery_consent', $consentId,
            ['project_id' => $projectId, 'method' => $method, 'show_company_name' => $showCompanyName], $grantedBy);
        return $consentId;
    }
}

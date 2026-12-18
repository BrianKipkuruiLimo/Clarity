<?php

declare(strict_types=1);

/**
 * Handling companies created from visitor enquiries (D-044, D-050). Super Administrator only.
 * A visitor's company is either confirmed as a new client, or merged into the existing client
 * it really belongs to, keeping one account per company.
 */
final class CompanyService
{
    /** Confirm a visitor's company as a genuine new client, after checking off-platform. */
    public static function verify(int $companyId, int $actorId): void
    {
        $changed = Database::execute(
            "UPDATE companies SET status = 'active', verified_at = UTC_TIMESTAMP(), verified_by = :actor WHERE id = :id AND status = 'unverified' AND is_studio = FALSE",
            ['actor' => $actorId, 'id' => $companyId]
        );
        if ($changed === 0) {
            throw ValidationException::single('', 'Only an unverified visitor enquiry can be confirmed.');
        }
        AuditLog::record('company.verified', 'company', $companyId, [], $actorId);
    }

    /**
     * Move everything from a visitor's unverified company into an existing client: orders (their
     * files and payments follow through ON UPDATE CASCADE), company-level files and download
     * requests. The visitor's pending account is disabled, and the empty company is archived
     * rather than deleted so the audit trail still resolves.
     *
     * @return int number of orders moved
     * @throws ValidationException
     */
    public static function merge(int $sourceCompanyId, int $targetCompanyId, int $actorId): int
    {
        if ($sourceCompanyId === $targetCompanyId) {
            throw ValidationException::single('target_company_id', 'Choose a different client to merge into.');
        }
        return Database::transaction(static function () use ($sourceCompanyId, $targetCompanyId, $actorId): int {
            $companies = Database::fetchAll(
                'SELECT id, status, is_studio FROM companies WHERE id IN (:source, :target) FOR UPDATE',
                ['source' => $sourceCompanyId, 'target' => $targetCompanyId]
            );
            $byId = array_column($companies, null, 'id');
            $source = $byId[$sourceCompanyId] ?? null;
            $target = $byId[$targetCompanyId] ?? null;
            if ($source === null || $source['status'] !== 'unverified') {
                throw ValidationException::single('', 'Only an unverified visitor enquiry can be merged.');
            }
            if ($target === null || (bool) $target['is_studio'] || $target['status'] !== 'active') {
                throw ValidationException::single('target_company_id', 'Choose an existing client to merge into.');
            }
            if (Database::fetchValue('SELECT 1 FROM projects WHERE company_id = :id', ['id' => $sourceCompanyId])) {
                // Projects carry consent records tied to the company; they are never created for visitors.
                throw ValidationException::single('', 'This enquiry has gallery projects, so it cannot be merged automatically.');
            }
            $orders = (int) Database::execute('UPDATE orders SET company_id = :target WHERE company_id = :source',
                ['target' => $targetCompanyId, 'source' => $sourceCompanyId]);
            // Company-level files (not attached to an order) and requests have no cascade, so move them here.
            Database::execute('UPDATE files SET company_id = :target WHERE company_id = :source AND order_id IS NULL',
                ['target' => $targetCompanyId, 'source' => $sourceCompanyId]);
            Database::execute('UPDATE download_requests SET company_id = :target WHERE company_id = :source',
                ['target' => $targetCompanyId, 'source' => $sourceCompanyId]);
            $visitor = Database::fetchOne("SELECT id FROM users WHERE company_id = :id AND role = 'client'", ['id' => $sourceCompanyId]);
            if ($visitor !== null) {
                // The visitor account cannot move: the target already has its one client account.
                // It is disabled (and signed out); its contact details stay on record for the history.
                Database::execute(
                    "UPDATE users SET status = 'disabled', session_version = session_version + 1 WHERE id = :id",
                    ['id' => $visitor['id']]
                );
                AccessCodeService::revokeOpenCodes((int) $visitor['id']);
            }
            Database::execute("UPDATE companies SET status = 'archived' WHERE id = :id", ['id' => $sourceCompanyId]);
            AuditLog::record('company.merged', 'company', $sourceCompanyId,
                ['into_company_id' => $targetCompanyId, 'orders' => $orders, 'visitor_user_id' => $visitor['id'] ?? null], $actorId);
            return $orders;
        });
    }
}

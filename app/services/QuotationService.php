<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Database.php';

final class QuotationService
{
    public static function revise(int $quotationId, string $amount, string $notes, int $userId): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $next = $pdo->prepare('SELECT COALESCE(MAX(revision_no), 0) + 1 FROM quotation_revisions WHERE quotation_id = :quotation_id');
            $next->execute(['quotation_id' => $quotationId]);
            $revisionNo = (int) $next->fetchColumn();

            $insert = $pdo->prepare(
                'INSERT INTO quotation_revisions (quotation_id, revision_no, amount, notes, created_by)
                 VALUES (:quotation_id, :revision_no, :amount, :notes, :created_by)'
            );
            $insert->execute([
                'quotation_id' => $quotationId,
                'revision_no' => $revisionNo,
                'amount' => $amount,
                'notes' => $notes,
                'created_by' => $userId,
            ]);

            $update = $pdo->prepare(
                "UPDATE quotations SET status = 'under_discussion', initial_amount = :amount, updated_at = UTC_TIMESTAMP() WHERE id = :id"
            );
            $update->execute(['amount' => $amount, 'id' => $quotationId]);
            $pdo->commit();
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }
}

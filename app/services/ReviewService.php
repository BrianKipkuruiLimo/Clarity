<?php

declare(strict_types=1);

/** Client reviews with moderation (D-042). */
final class ReviewService
{
    public const PER_PAGE = 12;

    public static function forOrder(int $orderId): ?array
    {
        return Database::fetchOne('SELECT * FROM reviews WHERE order_id = :id', ['id' => $orderId]);
    }

    /** Completed orders of this company that have no review yet. */
    public static function reviewableOrders(int $companyId): array
    {
        return Database::fetchAll(
            "SELECT o.id, o.title FROM orders o LEFT JOIN reviews r ON r.order_id = o.id
             WHERE o.company_id = :id AND o.status = 'completed_delivered' AND r.id IS NULL ORDER BY o.updated_at DESC",
            ['id' => $companyId]
        );
    }

    /** @throws ValidationException */
    public static function submit(int $orderId, int $companyId, int $clientUserId, array $input): int
    {
        $errors = [];
        $rating = Validators::integer((string) ($input['rating'] ?? ''));
        if ($rating === null || $rating < 1 || $rating > 5) {
            $errors['rating'] = 'Choose a rating from 1 to 5 stars.';
        }
        $comment = Validators::optionalText($input['comment'] ?? null, 2000);
        if ($comment === false) {
            $errors['comment'] = 'Your comment can be up to 2,000 characters.';
        }
        $showAs = Validators::oneOf($input['show_as'] ?? null, ['company', 'anonymous']);
        if ($showAs === null) {
            $errors['show_as'] = 'Choose how your review is shown.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return Database::transaction(static function () use ($orderId, $companyId, $clientUserId, $rating, $comment, $showAs): int {
            $order = Database::fetchOne('SELECT id, company_id, status, project_id FROM orders WHERE id = :id FOR UPDATE', ['id' => $orderId]);
            if ($order === null || (int) $order['company_id'] !== $companyId || $order['status'] !== 'completed_delivered') {
                throw ValidationException::single('', 'You can review an order once it is completed.');
            }
            if (self::forOrder($orderId) !== null) {
                throw ValidationException::single('', 'You have already reviewed this order.');
            }
            $id = Database::insert(
                'INSERT INTO reviews (order_id, company_id, project_id, rating, comment, show_as, created_by)
                 VALUES (:order_id, :company_id, :project_id, :rating, :comment, :show_as, :created_by)',
                ['order_id' => $orderId, 'company_id' => $companyId, 'project_id' => $order['project_id'], 'rating' => $rating,
                 'comment' => $comment ?: null, 'show_as' => $showAs, 'created_by' => $clientUserId]
            );
            AuditLog::record('review.submitted', 'review', $id, ['order_id' => $orderId, 'rating' => $rating], $clientUserId);
            return $id;
        });
    }

    /**
     * Approve (publish) or reject (hide) a review. An approved review can later be hidden and a
     * rejected one approved; each decision is kept in the audit log.
     *
     * @throws ValidationException
     */
    public static function moderate(int $reviewId, string $decision, mixed $note, int $actorId): void
    {
        $status = match ($decision) { 'approve' => 'approved', 'reject' => 'rejected', default => null };
        if ($status === null) {
            throw ValidationException::single('', 'Choose approve or reject.');
        }
        $noteText = $status === 'rejected' ? Validators::text($note, 500) : Validators::optionalText($note, 500);
        if ($status === 'rejected' && $noteText === null) {
            throw ValidationException::single('moderation_note', 'Give a short reason for rejecting (kept for the studio, not shown publicly).');
        }
        if ($noteText === false) {
            throw ValidationException::single('moderation_note', 'The note can be up to 500 characters.');
        }
        Database::transaction(static function () use ($reviewId, $status, $noteText, $actorId): void {
            $review = Database::fetchOne('SELECT id, status FROM reviews WHERE id = :id FOR UPDATE', ['id' => $reviewId]);
            if ($review === null) {
                throw ValidationException::single('', 'That review no longer exists.');
            }
            if ($review['status'] === $status) {
                throw ValidationException::single('', 'The review is already ' . $status . '.');
            }
            Database::execute(
                'UPDATE reviews SET status = :status, moderated_by = :actor, moderated_at = UTC_TIMESTAMP(), moderation_note = :note WHERE id = :id',
                ['status' => $status, 'actor' => $actorId, 'note' => $noteText ?: null, 'id' => $reviewId]
            );
            AuditLog::record('review.' . $status, 'review', $reviewId, ['from' => $review['status']], $actorId);
        });
    }

    /** Approved reviews for the public page, newest first. */
    public static function publicList(int $page, int $perPage = self::PER_PAGE): array
    {
        $page = max(1, $page);
        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM reviews WHERE status = 'approved'");
        $items = Database::fetchAll(
            "SELECT r.id, r.rating, r.comment, r.created_at, IF(r.show_as = 'company', c.name, NULL) AS display_name
             FROM reviews r JOIN companies c ON c.id = r.company_id
             WHERE r.status = 'approved' ORDER BY r.created_at DESC, r.id DESC LIMIT " . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage)
        );
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $perPage))];
    }

    /** @return array{count: int, average: ?float} */
    public static function stats(): array
    {
        $row = Database::fetchOne("SELECT COUNT(*) AS count, AVG(rating) AS average FROM reviews WHERE status = 'approved'");
        return ['count' => (int) $row['count'], 'average' => $row['average'] === null ? null : round((float) $row['average'], 1)];
    }

    public static function adminList(?string $status): array
    {
        return Database::fetchAll(
            'SELECT r.*, c.name AS company_name, o.title AS order_title, u.name AS moderated_by_name
             FROM reviews r JOIN companies c ON c.id = r.company_id JOIN orders o ON o.id = r.order_id LEFT JOIN users u ON u.id = r.moderated_by '
            . ($status === null ? '' : 'WHERE r.status = :status ') . 'ORDER BY r.status = \'pending\' DESC, r.created_at DESC LIMIT 300',
            $status === null ? [] : ['status' => $status]
        );
    }

    public static function stars(int $rating): string
    {
        return str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
    }
}

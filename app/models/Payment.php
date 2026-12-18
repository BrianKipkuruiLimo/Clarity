<?php

declare(strict_types=1);

final class Payment
{
    public const METHODS = [
        'mpesa_manual' => 'M-Pesa (recorded manually)',
        'cash' => 'Cash',
        'bank_transfer' => 'Bank transfer',
        'cheque' => 'Cheque',
        'card' => 'Card',
        'other' => 'Other',
    ];

    /** Methods where a reference (transaction code, cheque number) is required. */
    public const NEEDS_REFERENCE = ['mpesa_manual', 'bank_transfer', 'cheque'];

    /** Receipt number, e.g. RCP-2026-000042. The id is the sequence; the year is when it was recorded. */
    public static function receiptNumber(array $payment): string
    {
        return sprintf('RCP-%s-%06d', substr((string) $payment['created_at'], 0, 4), (int) $payment['id']);
    }

    public static function methodLabel(string $method): string
    {
        return self::METHODS[$method] ?? label($method);
    }

    public static function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT p.*, o.title AS order_title, o.agreed_amount, c.name AS company_name, c.contact_name, c.phone AS company_phone,
                    c.email AS company_email, c.address AS company_address, r.name AS recorded_by_name, v.name AS voided_by_name
             FROM payments p
             JOIN orders o ON o.id = p.order_id
             JOIN companies c ON c.id = p.company_id
             LEFT JOIN users r ON r.id = p.recorded_by
             LEFT JOIN users v ON v.id = p.voided_by
             WHERE p.id = :id',
            ['id' => $id]
        );
    }

    public static function forOrder(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT p.*, r.name AS recorded_by_name, v.name AS voided_by_name
             FROM payments p LEFT JOIN users r ON r.id = p.recorded_by LEFT JOIN users v ON v.id = p.voided_by
             WHERE p.order_id = :id ORDER BY p.paid_on, p.id',
            ['id' => $orderId]
        );
    }

    /**
     * Agreed amount, confirmed payments and what is left, calculated from the records each time
     * (D-039) so a stored balance can never go stale. Voided payments do not count.
     *
     * @return array{agreed: ?string, paid: string, balance: ?string, credit: ?string}
     */
    public static function summary(int $orderId): array
    {
        $row = Database::fetchOne(
            "SELECT o.agreed_amount,
                    COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.order_id = o.id AND p.status = 'confirmed'), 0) AS paid
             FROM orders o WHERE o.id = :id",
            ['id' => $orderId]
        );
        $paidCents = amount_to_cents((string) ($row['paid'] ?? '0'));
        if ($row === null || $row['agreed_amount'] === null) {
            return ['agreed' => null, 'paid' => cents_to_amount($paidCents), 'balance' => null, 'credit' => null];
        }
        $difference = amount_to_cents((string) $row['agreed_amount']) - $paidCents;
        return [
            'agreed' => (string) $row['agreed_amount'],
            'paid' => cents_to_amount($paidCents),
            'balance' => cents_to_amount(max(0, $difference)),
            'credit' => $difference < 0 ? cents_to_amount(-$difference) : null,
        ];
    }

    /** Payments for the studio list, newest first. */
    public static function adminList(?string $status, ?string $method, ?string $from, ?string $to): array
    {
        $conditions = [];
        $parameters = [];
        foreach (['status' => $status, 'method' => $method] as $column => $value) {
            if ($value !== null) {
                $conditions[] = "p.{$column} = :{$column}";
                $parameters[$column] = $value;
            }
        }
        if ($from !== null) {
            $conditions[] = 'p.paid_on >= :from';
            $parameters['from'] = $from;
        }
        if ($to !== null) {
            $conditions[] = 'p.paid_on <= :to';
            $parameters['to'] = $to;
        }
        return Database::fetchAll(
            'SELECT p.id, p.order_id, p.amount, p.currency, p.paid_on, p.method, p.reference, p.status, p.created_at,
                    c.name AS company_name, o.title AS order_title
             FROM payments p JOIN companies c ON c.id = p.company_id JOIN orders o ON o.id = p.order_id '
            . ($conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions))
            . ' ORDER BY p.paid_on DESC, p.id DESC LIMIT 500',
            $parameters
        );
    }

    /** Orders with an agreed price that is not fully paid, largest balance first. */
    public static function outstandingOrders(?int $companyId = null): array
    {
        return Database::fetchAll(
            "SELECT o.id, o.title, o.status, o.agreed_amount, o.currency, c.name AS company_name, c.id AS company_id,
                    COALESCE(SUM(CASE WHEN p.status = 'confirmed' THEN p.amount END), 0) AS paid,
                    o.agreed_amount - COALESCE(SUM(CASE WHEN p.status = 'confirmed' THEN p.amount END), 0) AS balance
             FROM orders o
             JOIN companies c ON c.id = o.company_id
             LEFT JOIN payments p ON p.order_id = o.id
             WHERE o.agreed_amount IS NOT NULL" . ($companyId !== null ? ' AND o.company_id = :company_id' : '') . "
             GROUP BY o.id, o.title, o.status, o.agreed_amount, o.currency, c.name, c.id
             HAVING balance > 0
             ORDER BY balance DESC, o.id",
            $companyId !== null ? ['company_id' => $companyId] : []
        );
    }
}

<?php

declare(strict_types=1);

final class Order
{
    public const STATUSES = [
        'order_received' => 'Order received',
        'brief_under_review' => 'Brief under review',
        'quotation_sent' => 'Quotation sent',
        'awaiting_approval_payment' => 'Awaiting client approval / payment',
        'design_in_progress' => 'Design in progress',
        'draft_submitted' => 'Draft submitted for review',
        'revision_requested' => 'Revision requested',
        'client_approval' => 'Client approval',
        'production_printing' => 'Production / printing',
        'completed_delivered' => 'Completed / delivered',
    ];

    /** Human order number, e.g. ORD-000042. */
    public static function reference(int $orderId): string
    {
        return sprintf('ORD-%06d', $orderId);
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status] ?? label($status);
    }

    public static function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT o.*, c.name AS company_name, c.status AS company_status, c.contact_name AS company_contact,
                    c.email AS company_email, c.phone AS company_phone,
                    u.name AS client_name, u.status AS client_status,
                    rp.title AS reference_title, rp.slug AS reference_slug
             FROM orders o
             JOIN companies c ON c.id = o.company_id
             LEFT JOIN users u ON u.id = o.client_user_id
             LEFT JOIN projects rp ON rp.id = o.reference_project_id
             WHERE o.id = :id',
            ['id' => $id]
        );
    }

    /** Orders for the studio inbox, newest first. */
    public static function adminList(?string $status, ?string $type, int $limit = 200): array
    {
        $conditions = [];
        $parameters = [];
        if ($status !== null) {
            $conditions[] = 'o.status = :status';
            $parameters['status'] = $status;
        }
        if ($type !== null) {
            $conditions[] = 'o.order_type = :type';
            $parameters['type'] = $type;
        }
        return Database::fetchAll(
            'SELECT o.id, o.title, o.order_type, o.source, o.status, o.agreed_amount, o.currency, o.created_at,
                    c.name AS company_name, c.status AS company_status
             FROM orders o JOIN companies c ON c.id = o.company_id '
            . ($conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions))
            . ' ORDER BY o.created_at DESC, o.id DESC LIMIT ' . max(1, $limit),
            $parameters
        );
    }

    public static function items(int $orderId): array
    {
        $rows = Database::fetchAll('SELECT * FROM order_items WHERE order_id = :id ORDER BY id', ['id' => $orderId]);
        foreach ($rows as &$row) {
            $row['specifications'] = $row['specifications'] === null ? [] : (json_decode((string) $row['specifications'], true) ?: []);
        }
        unset($row);
        return $rows;
    }

    public static function statusHistory(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT h.*, u.name AS changed_by_name, u.role AS changed_by_role
             FROM order_status_history h LEFT JOIN users u ON u.id = h.changed_by
             WHERE h.order_id = :id ORDER BY h.changed_at, h.id',
            ['id' => $orderId]
        );
    }

    public static function files(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT f.id, f.category, f.title, f.original_name, f.mime_type, f.size_bytes, f.created_at, f.client_visible, u.name AS uploaded_by_name
             FROM files f LEFT JOIN users u ON u.id = f.uploaded_by
             WHERE f.order_id = :id AND f.deleted_at IS NULL ORDER BY f.created_at, f.id',
            ['id' => $orderId]
        );
    }

    /** Existing accounts whose email or phone matches this order's company contact (guest enquiries). */
    public static function possibleExistingClients(array $order): array
    {
        if ($order['company_status'] !== 'unverified' || ($order['company_email'] === null && $order['company_phone'] === null)) {
            return [];
        }
        return Database::fetchAll(
            "SELECT u.id, u.name, u.email, u.phone, u.company_id, c.name AS company_name
             FROM users u JOIN companies c ON c.id = u.company_id
             WHERE u.role = 'client' AND u.company_id <> :company_id
               AND ((:email IS NOT NULL AND u.email = :email2) OR (:phone IS NOT NULL AND u.phone = :phone2))",
            ['company_id' => $order['company_id'], 'email' => $order['company_email'], 'email2' => $order['company_email'],
             'phone' => $order['company_phone'], 'phone2' => $order['company_phone']]
        );
    }
}

<?php

declare(strict_types=1);

/**
 * Transactional email for the events in D-037. Messages are written to `notifications` inside
 * the caller's transaction (so a rolled-back action sends nothing) and sent once the request
 * has finished its work. Failures stay in the table for staff to retry.
 */
final class NotificationService
{
    /** Stages that tell the client something they need to act on or know (D-037). */
    public const CLIENT_STAGES = ['awaiting_approval_payment', 'draft_submitted', 'completed_delivered'];

    public const EVENTS = [
        'order.received' => 'Order received (client)',
        'order.received_studio' => 'New order (studio)',
        'quotation.sent' => 'Quotation sent',
        'order.status_changed' => 'Stage changed',
        'payment.recorded' => 'Payment recorded',
        'download_request.approved' => 'Download request approved',
        'download_request.rejected' => 'Download request declined',
    ];

    /** @var int[] notifications queued during this request */
    private static array $queued = [];

    public static function orderReceived(int $orderId): void
    {
        $order = self::order($orderId);
        $reference = Order::reference($orderId);
        $isQuote = $order['order_type'] === 'quotation';
        self::toClient($order, 'order.received',
            ($isQuote ? 'Quotation request ' : 'Order ') . $reference . ' received',
            "Thank you. We have received your " . ($isQuote ? 'quotation request' : 'order') . " \"{$order['title']}\" ({$reference}).\n\n"
            . ($isQuote ? "We will review the brief and send you a quotation." : "We will review the brief and be in touch about the next steps.")
        );
        $body = "A new " . ($isQuote ? 'quotation request' : 'direct order') . " has arrived.\n\n"
            . "Reference: {$reference}\nClient: {$order['company_name']}" . ($order['company_status'] === 'unverified' ? ' (visitor, not yet verified)' : '') . "\n"
            . "Title: {$order['title']}\n\nOpen it: " . self::url('/admin/orders/view?id=' . $orderId);
        foreach (self::studioRecipients() as [$userId, $email]) {
            self::queue($userId, $email, 'order.received_studio', 'New ' . ($isQuote ? 'quotation request' : 'order') . ' ' . $reference . ': ' . $order['title'], $body, $orderId);
        }
    }

    public static function quotationSent(int $orderId, int $revisionNo, string $amount, ?string $validUntil): void
    {
        $order = self::order($orderId);
        self::toClient($order, 'quotation.sent',
            ($revisionNo > 1 ? 'Revised quotation' : 'Quotation') . ' for ' . Order::reference($orderId),
            ($revisionNo > 1 ? "We have revised the quotation" : "Your quotation is ready") . " for \"{$order['title']}\".\n\n"
            . "Amount: " . money($amount, $order['currency']) . "\n"
            . ($validUntil !== null ? "Valid until: " . format_date($validUntil) . "\n" : '')
            . "\nPlease review it and accept or decline.",
            '/account/quotation?order=' . $orderId
        );
    }

    public static function statusChanged(int $orderId, string $toStatus): void
    {
        if (!in_array($toStatus, self::CLIENT_STAGES, true)) {
            return;
        }
        $order = self::order($orderId);
        $text = match ($toStatus) {
            'awaiting_approval_payment' => "The price for \"{$order['title']}\" is agreed. We are waiting for your approval or payment before design work starts.",
            'draft_submitted' => "A draft for \"{$order['title']}\" is ready for your review. Let us know what you think, or what you would like changed.",
            default => "\"{$order['title']}\" is complete. Thank you for working with us. You can leave a review from your account.",
        };
        self::toClient($order, 'order.status_changed', Order::reference($orderId) . ': ' . Order::statusLabel($toStatus), $text);
    }

    public static function paymentRecorded(int $paymentId): void
    {
        $payment = Payment::find($paymentId);
        $order = self::order((int) $payment['order_id']);
        $summary = Payment::summary((int) $payment['order_id']);
        self::toClient($order, 'payment.recorded', 'Payment received: ' . Payment::receiptNumber($payment),
            "We have recorded your payment of " . money($payment['amount'], $order['currency']) . " for \"{$order['title']}\" ("
            . Order::reference((int) $order['id']) . ").\n\nReceipt: " . Payment::receiptNumber($payment)
            . ($summary['balance'] !== null ? "\nBalance remaining: " . money($summary['balance'], $order['currency']) : ''),
            '/account/receipt?id=' . $paymentId
        );
    }

    public static function downloadReviewed(int $requestId): void
    {
        $request = Database::fetchOne(
            'SELECT r.*, COALESCE(f.title, f.original_name) AS file_name, f.order_id FROM download_requests r JOIN files f ON f.id = r.file_id WHERE r.id = :id',
            ['id' => $requestId]
        );
        $recipient = self::companyRecipient((int) $request['company_id']);
        if ($recipient === null) {
            return;
        }
        $approved = $request['status'] === 'approved';
        $text = match (true) {
            !$approved => "Your request for a copy of \"{$request['file_name']}\" was declined.\n\nReason: {$request['review_note']}",
            $request['delivery_method'] === 'portal_download' => "Your request for a copy of \"{$request['file_name']}\" is approved. You can download it from your account up to "
                . (int) $request['max_downloads'] . " times until " . format_datetime($request['download_expires_at']) . '.',
            default => "Your request for a copy of \"{$request['file_name']}\" is approved. We are sending it to you directly"
                . ($request['review_note'] ? ": {$request['review_note']}" : '.'),
        };
        self::queue($recipient[0], $recipient[1], 'download_request.' . ($approved ? 'approved' : 'rejected'),
            'Download request ' . ($approved ? 'approved' : 'declined') . ': ' . $request['file_name'],
            self::wrap($text, $recipient[2] ? self::url($request['order_id'] ? '/account/orders/view?id=' . (int) $request['order_id'] : '/account/brand-assets') : null),
            $request['order_id'] === null ? null : (int) $request['order_id']);
    }

    /** Send everything queued during this request. Registered as a shutdown function. */
    public static function deliverQueued(): void
    {
        $ids = self::$queued;
        self::$queued = [];
        if ($ids === []) {
            return;
        }
        // Let the browser have its response before talking to the mail server, where supported.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        foreach ($ids as $id) {
            try {
                self::deliver($id);
            } catch (Throwable $exception) {
                error_log('Notification ' . $id . ' could not be processed: ' . $exception->getMessage());
            }
        }
    }

    /** Try to send one pending or failed message. Returns true when it was sent. */
    public static function deliver(int $id): bool
    {
        // Claim the row first so two requests never send the same message twice.
        $claimed = Database::execute(
            "UPDATE notifications SET attempts = attempts + 1, status = 'pending'
             WHERE id = :id AND channel = 'email' AND status IN ('pending', 'failed') AND attempts < 250",
            ['id' => $id]
        );
        if ($claimed === 0) {
            return false;
        }
        $message = Database::fetchOne('SELECT recipient, subject, body FROM notifications WHERE id = :id', ['id' => $id]);
        try {
            Mailer::send((string) $message['recipient'], (string) $message['subject'], (string) $message['body']);
        } catch (Throwable $exception) {
            Database::execute("UPDATE notifications SET status = 'failed', last_error = :error WHERE id = :id",
                ['error' => substr($exception->getMessage(), 0, 500), 'id' => $id]);
            return false;
        }
        Database::execute("UPDATE notifications SET status = 'sent', sent_at = UTC_TIMESTAMP(), last_error = NULL WHERE id = :id", ['id' => $id]);
        return true;
    }

    /** Retry failed messages (staff action). Returns [sent, still failing]. */
    public static function retry(array $ids, int $actorId): array
    {
        $sent = 0;
        foreach ($ids as $id) {
            $sent += self::deliver((int) $id) ? 1 : 0;
        }
        AuditLog::record('notification.retried', 'notification', count($ids) === 1 ? (int) $ids[0] : null, ['count' => count($ids), 'sent' => $sent], $actorId);
        return [$sent, count($ids) - $sent];
    }

    public static function adminList(?string $status, int $limit = 200): array
    {
        $where = $status === null ? '' : 'WHERE n.status = :status';
        return Database::fetchAll(
            "SELECT n.*, u.name AS user_name FROM notifications n LEFT JOIN users u ON u.id = n.user_id $where ORDER BY n.id DESC LIMIT " . max(1, min(500, $limit)),
            $status === null ? [] : ['status' => $status]
        );
    }

    public static function failedCount(): int
    {
        return (int) Database::fetchValue("SELECT COUNT(*) FROM notifications WHERE status = 'failed'");
    }

    private static function toClient(array $order, string $event, string $subject, string $text, ?string $accountPath = null): void
    {
        $recipient = self::companyRecipient((int) $order['company_id']);
        if ($recipient === null) {
            return;
        }
        [$userId, $email, $canSignIn, $isPending] = $recipient;
        $link = $canSignIn ? self::url($accountPath ?? '/account/orders/view?id=' . (int) $order['id']) : null;
        if (!$canSignIn) {
            $text .= $isPending
                ? "\n\nWe will send you an access code so you can follow your orders online."
                : "\n\nReply to this email or contact us if you have any questions.";
        }
        self::queue($userId, $email, $event, $subject, self::wrap($text, $link), (int) $order['id']);
    }

    /**
     * The client's email: their account's, or the company contact's when there is no account.
     * A disabled account gets nothing. Phone-only clients get no email (SMS is for access codes).
     *
     * @return array{0: ?int, 1: string, 2: bool, 3: bool}|null [user id, email, can sign in, account pending]
     */
    private static function companyRecipient(int $companyId): ?array
    {
        $company = Database::fetchOne('SELECT email, status FROM companies WHERE id = :id', ['id' => $companyId]);
        $user = Database::fetchOne("SELECT id, email, status FROM users WHERE company_id = :id AND role = 'client'", ['id' => $companyId]);
        if ($company === null || $company['status'] === 'archived' || ($user !== null && $user['status'] === 'disabled')) {
            return null;
        }
        $email = $user['email'] ?? null ?: $company['email'];
        if ($email === null || $email === '') {
            return null;
        }
        return [$user === null ? null : (int) $user['id'], (string) $email, ($user['status'] ?? '') === 'active', ($user['status'] ?? '') === 'pending'];
    }

    /** @return array<int, array{0: ?int, 1: string}> */
    private static function studioRecipients(): array
    {
        $configured = array_filter(array_map('trim', explode(',', (string) Config::get('mail.studio_recipients'))));
        if ($configured !== []) {
            return array_map(static fn (string $email): array => [null, $email], array_values(array_filter($configured, static fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)));
        }
        $admins = Database::fetchAll("SELECT id, email FROM users WHERE role = 'super_admin' AND status = 'active' AND email IS NOT NULL");
        return array_map(static fn (array $row): array => [(int) $row['id'], (string) $row['email']], $admins);
    }

    private static function queue(?int $userId, string $email, string $event, string $subject, string $body, ?int $orderId): void
    {
        $subject = text_truncate((string) preg_replace('/[\r\n]+/', ' ', $subject), 250);
        self::$queued[] = Database::insert(
            "INSERT INTO notifications (user_id, recipient, channel, event, subject, body, order_id) VALUES (:user_id, :recipient, 'email', :event, :subject, :body, :order_id)",
            ['user_id' => $userId, 'recipient' => $email, 'event' => $event, 'subject' => $subject, 'body' => $body, 'order_id' => $orderId]
        );
        static $registered = false;
        if (!$registered) {
            register_shutdown_function([self::class, 'deliverQueued']);
            $registered = true;
        }
    }

    private static function order(int $orderId): array
    {
        return Database::fetchOne(
            'SELECT o.*, c.name AS company_name, c.status AS company_status FROM orders o JOIN companies c ON c.id = o.company_id WHERE o.id = :id',
            ['id' => $orderId]
        ) ?? throw new RuntimeException('Order not found for notification.');
    }

    private static function wrap(string $text, ?string $link): string
    {
        return "Hello,\n\n" . $text . ($link !== null ? "\n\nView it in your account: " . $link : '')
            . "\n\n" . Config::get('app.name') . "\n\nThis is an automatic message about your order.";
    }

    private static function url(string $path): string
    {
        return Config::get('app.url') . $path;
    }
}

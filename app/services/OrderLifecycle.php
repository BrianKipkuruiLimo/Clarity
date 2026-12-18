<?php

declare(strict_types=1);

/**
 * The approved ten-stage order lifecycle (D-010) and the moves allowed between stages (D-047).
 * Every change writes order_status_history with the time and the responsible account.
 */
final class OrderLifecycle
{
    /**
     * Normal moves. Moves into and out of "Quotation sent" happen through the quotation itself
     * (sending, acceptance, rejection), so the quotation and the order cannot disagree.
     */
    public const NEXT = [
        'order_received' => ['brief_under_review'],
        'brief_under_review' => ['awaiting_approval_payment', 'design_in_progress'],
        'quotation_sent' => [],
        'awaiting_approval_payment' => ['design_in_progress'],
        'design_in_progress' => ['draft_submitted'],
        'draft_submitted' => ['revision_requested', 'client_approval'],
        'revision_requested' => ['design_in_progress', 'draft_submitted'],
        'client_approval' => ['production_printing', 'completed_delivered'],
        'production_printing' => ['completed_delivered'],
        'completed_delivered' => [],
    ];

    /** Stages that mean work has been agreed: an order cannot reach them without an agreed price. */
    private const NEEDS_AGREED_PRICE = ['awaiting_approval_payment', 'design_in_progress', 'draft_submitted',
        'revision_requested', 'client_approval', 'production_printing', 'completed_delivered'];

    /** Normal next stages available from the current one. */
    public static function nextStages(array $order): array
    {
        return self::NEXT[$order['status']] ?? [];
    }

    /**
     * Move an order to another stage by hand.
     * Normal moves need manage_orders. Any other move (e.g. correcting a mistake) is a
     * correction: Super Administrator only, with a note explaining why.
     *
     * @param string $expectedStatus the stage the person saw, so two people acting at once do not overwrite each other
     * @throws ValidationException
     */
    public static function changeStatus(int $orderId, string $expectedStatus, string $toStatus, mixed $note, int $actorId, bool $isSuperAdmin): void
    {
        if (!array_key_exists($toStatus, Order::STATUSES)) {
            throw ValidationException::single('to_status', 'Choose a valid stage.');
        }
        $noteText = Validators::optionalText($note, 1000);
        if ($noteText === false) {
            throw ValidationException::single('status_note', 'The note can be up to 1,000 characters.');
        }
        Database::transaction(static function () use ($orderId, $expectedStatus, $toStatus, $noteText, $actorId, $isSuperAdmin): void {
            $order = self::lock($orderId, $expectedStatus);
            $isNormal = in_array($toStatus, self::NEXT[$order['status']], true);
            if ($toStatus === $order['status']) {
                throw ValidationException::single('to_status', 'The order is already at that stage.');
            }
            if (!$isNormal) {
                if (!$isSuperAdmin) {
                    throw ValidationException::single('to_status', 'That move is not part of the normal workflow. Ask the Super Administrator to make the correction.');
                }
                if ($noteText === null) {
                    throw ValidationException::single('status_note', 'Explain why this correction is needed.');
                }
            }
            if (in_array($toStatus, self::NEEDS_AGREED_PRICE, true) && $order['agreed_amount'] === null) {
                throw ValidationException::single('to_status', 'The price has not been agreed yet. Send a quotation and record the client\'s acceptance first.');
            }
            self::record($order, $toStatus, $actorId, $isNormal ? $noteText : 'Correction: ' . $noteText);
        });
    }

    /**
     * Lock an order row and confirm it is still at the stage the person saw.
     *
     * @throws ValidationException
     */
    public static function lock(int $orderId, ?string $expectedStatus = null): array
    {
        $order = Database::fetchOne('SELECT * FROM orders WHERE id = :id FOR UPDATE', ['id' => $orderId]);
        if ($order === null) {
            throw ValidationException::single('', 'This order no longer exists.');
        }
        if ($expectedStatus !== null && $order['status'] !== $expectedStatus) {
            throw ValidationException::single('', 'Someone else changed this order a moment ago. It is now at "' . Order::statusLabel($order['status']) . '". Check and try again.');
        }
        return $order;
    }

    /** Write the new stage and its history entry. Call inside a transaction with the order locked. */
    public static function record(array $order, string $toStatus, ?int $actorId, ?string $note): void
    {
        if ($order['status'] === $toStatus) {
            return;
        }
        Database::execute('UPDATE orders SET status = :status WHERE id = :id', ['status' => $toStatus, 'id' => $order['id']]);
        Database::execute(
            'INSERT INTO order_status_history (order_id, from_status, to_status, changed_by, note)
             VALUES (:order_id, :from_status, :to_status, :changed_by, :note)',
            ['order_id' => $order['id'], 'from_status' => $order['status'], 'to_status' => $toStatus, 'changed_by' => $actorId, 'note' => $note]
        );
        AuditLog::record('order.status_changed', 'order', (int) $order['id'], ['from' => $order['status'], 'to' => $toStatus], $actorId);
        NotificationService::statusChanged((int) $order['id'], $toStatus);
    }

    /**
     * Record an instruction, agreement or decision from an off-platform conversation.
     * Notes are never edited or deleted, so the order history stays trustworthy.
     *
     * @throws ValidationException
     */
    public static function addNote(int $orderId, array $input, int $actorId): void
    {
        $errors = [];
        $type = Validators::oneOf($input['note_type'] ?? null, ['instruction', 'agreement', 'decision', 'general']);
        if ($type === null) {
            $errors['note_type'] = 'Choose what kind of note this is.';
        }
        $channel = null;
        if (($input['channel'] ?? '') !== '') {
            $channel = Validators::oneOf($input['channel'], ConsentService::CHANNELS);
            if ($channel === null) {
                $errors['channel'] = 'Choose a valid channel.';
            }
        }
        $body = Validators::text($input['body'] ?? null, 5000);
        if ($body === null) {
            $errors['body'] = 'Write the note (up to 5,000 characters).';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        if (!Database::fetchValue('SELECT 1 FROM orders WHERE id = :id', ['id' => $orderId])) {
            throw ValidationException::single('', 'This order no longer exists.');
        }
        $noteId = Database::insert(
            'INSERT INTO order_notes (order_id, note_type, channel, body, client_visible, created_by)
             VALUES (:order_id, :note_type, :channel, :body, :client_visible, :created_by)',
            ['order_id' => $orderId, 'note_type' => $type, 'channel' => $channel, 'body' => $body,
             'client_visible' => ($input['client_visible'] ?? '') === '1' ? 1 : 0, 'created_by' => $actorId]
        );
        AuditLog::record('order.note_added', 'order', $orderId, ['note_id' => $noteId, 'type' => $type]);
    }

    /** @throws ValidationException */
    public static function assignDesigner(int $orderId, mixed $designerId, int $actorId): void
    {
        $id = ($designerId === '' || $designerId === null) ? null : Validators::positiveInt($designerId);
        if ($id !== null && !Database::fetchValue(
            "SELECT 1 FROM users WHERE id = :id AND role IN ('designer', 'super_admin') AND status = 'active'",
            ['id' => $id]
        )) {
            throw ValidationException::single('assigned_designer_id', 'Choose an active designer.');
        }
        Database::execute('UPDATE orders SET assigned_designer_id = :designer WHERE id = :id', ['designer' => $id, 'id' => $orderId]);
        AuditLog::record('order.assigned', 'order', $orderId, ['designer_id' => $id], $actorId);
    }

    public static function notes(int $orderId, bool $clientView = false): array
    {
        return Database::fetchAll(
            'SELECT n.*, u.name AS created_by_name FROM order_notes n JOIN users u ON u.id = n.created_by
             WHERE n.order_id = :id' . ($clientView ? ' AND n.client_visible = TRUE' : '') . ' ORDER BY n.created_at DESC, n.id DESC',
            ['id' => $orderId]
        );
    }
}

<?php

declare(strict_types=1);

/**
 * Quotations (D-038): one per order, with immutable numbered revisions.
 * initial_amount is the first amount sent and is never changed; final_agreed_amount and
 * orders.agreed_amount are set only when the client accepts a specific revision.
 */
final class QuotationService
{
    public const MAX_LINES = 10;
    public const DEFAULT_VALID_DAYS = 14;

    /** Order stages from which a quotation can be sent. */
    private const SENDABLE_FROM = ['order_received', 'brief_under_review', 'quotation_sent'];

    public static function forOrder(int $orderId): ?array
    {
        self::expireDue($orderId);
        return Database::fetchOne('SELECT * FROM quotations WHERE order_id = :id', ['id' => $orderId]);
    }

    public static function revisions(int $quotationId): array
    {
        $rows = Database::fetchAll(
            'SELECT r.*, u.name AS created_by_name FROM quotation_revisions r JOIN users u ON u.id = r.created_by
             WHERE r.quotation_id = :id ORDER BY r.revision_no DESC',
            ['id' => $quotationId]
        );
        foreach ($rows as &$row) {
            $row['line_items'] = $row['line_items'] === null ? [] : (json_decode((string) $row['line_items'], true) ?: []);
        }
        unset($row);
        return $rows;
    }

    public static function decisions(int $quotationId): array
    {
        return Database::fetchAll(
            'SELECT d.*, r.revision_no, r.amount, u.name AS decided_by_name, u.role AS decided_by_role
             FROM quotation_decisions d
             JOIN quotation_revisions r ON r.id = d.revision_id
             JOIN users u ON u.id = d.decided_by
             WHERE d.quotation_id = :id ORDER BY d.created_at DESC, d.id DESC',
            ['id' => $quotationId]
        );
    }

    /** The newest revision that has been sent to the client, or null. */
    public static function latestSent(int $quotationId): ?array
    {
        foreach (self::revisions($quotationId) as $revision) {
            if ($revision['sent_at'] !== null) {
                return $revision;
            }
        }
        return null;
    }

    /**
     * Mark a sent quotation as expired once its validity date has passed. Done when the
     * quotation is read, so no scheduled job is needed.
     */
    public static function expireDue(int $orderId): void
    {
        $today = (new DateTimeImmutable('now', new DateTimeZone((string) Config::get('app.timezone', 'Africa/Nairobi'))))->format('Y-m-d');
        $quotation = Database::fetchOne(
            "SELECT id FROM quotations WHERE order_id = :id AND status = 'sent' AND valid_until IS NOT NULL AND valid_until < :today",
            ['id' => $orderId, 'today' => $today]
        );
        if ($quotation === null) {
            return;
        }
        $changed = Database::execute("UPDATE quotations SET status = 'expired' WHERE id = :id AND status = 'sent'", ['id' => $quotation['id']]);
        if ($changed > 0) {
            AuditLog::record('quotation.expired', 'quotation', (int) $quotation['id'], ['order_id' => $orderId], null);
        }
    }

    /**
     * Create a new revision. With $send, it goes to the client straight away; otherwise it is
     * saved as a draft that can be sent later. Either way the revision is never changed again:
     * a correction is a new revision.
     *
     * @throws ValidationException
     */
    public static function createRevision(int $orderId, array $input, bool $send, int $actorId): int
    {
        $errors = [];
        [$amount, $lines] = self::parseAmountAndLines($input, $errors);
        $scope = Validators::optionalText($input['scope_notes'] ?? null, 10000);
        if ($scope === false) {
            $errors['scope_notes'] = 'The scope notes can be up to 10,000 characters.';
        }
        $validUntil = Validators::date($input['valid_until'] ?? null);
        $today = self::today();
        if ($validUntil === null || $validUntil < $today) {
            $errors['valid_until'] = 'Enter a validity date from today onwards.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return Database::transaction(static function () use ($orderId, $amount, $lines, $scope, $validUntil, $send, $actorId): int {
            $order = OrderLifecycle::lock($orderId);
            if ($order['agreed_source'] === 'catalog_fixed') {
                throw ValidationException::single('', 'This is a direct order at a catalog price, so it does not need a quotation.');
            }
            $quotation = Database::fetchOne('SELECT * FROM quotations WHERE order_id = :id FOR UPDATE', ['id' => $orderId]);
            if ($quotation !== null && $quotation['status'] === 'accepted') {
                throw ValidationException::single('', 'The client has already accepted a quotation for this order. The agreed price cannot be revised here.');
            }
            if ($send && !in_array($order['status'], self::SENDABLE_FROM, true)) {
                throw ValidationException::single('', 'A quotation can only be sent before design work starts (the order is at "' . Order::statusLabel($order['status']) . '").');
            }
            if ($quotation === null) {
                $quotationId = Database::insert(
                    'INSERT INTO quotations (order_id, currency, created_by) VALUES (:order_id, :currency, :created_by)',
                    ['order_id' => $orderId, 'currency' => $order['currency'], 'created_by' => $actorId]
                );
                $quotation = ['id' => $quotationId, 'status' => 'draft', 'initial_amount' => null];
            }
            $revisionNo = 1 + (int) Database::fetchValue(
                'SELECT COALESCE(MAX(revision_no), 0) FROM quotation_revisions WHERE quotation_id = :id',
                ['id' => $quotation['id']]
            );
            $revisionId = Database::insert(
                'INSERT INTO quotation_revisions (quotation_id, revision_no, amount, line_items, scope_notes, valid_until, created_by, sent_at)
                 VALUES (:quotation_id, :revision_no, :amount, :line_items, :scope_notes, :valid_until, :created_by, :sent_at)',
                ['quotation_id' => $quotation['id'], 'revision_no' => $revisionNo, 'amount' => $amount,
                 'line_items' => $lines === [] ? null : json_encode($lines, JSON_UNESCAPED_UNICODE),
                 'scope_notes' => $scope, 'valid_until' => $validUntil, 'created_by' => $actorId,
                 'sent_at' => $send ? gmdate('Y-m-d H:i:s') : null]
            );
            AuditLog::record('quotation.revision_created', 'quotation', (int) $quotation['id'],
                ['revision_no' => $revisionNo, 'amount' => $amount, 'sent' => $send], $actorId);
            if ($send) {
                self::markSent($order, $quotation, $revisionId, $actorId);
            }
            return $revisionId;
        });
    }

    /**
     * Send the newest revision if it is still a draft.
     *
     * @throws ValidationException
     */
    public static function sendLatestDraft(int $orderId, int $actorId): void
    {
        Database::transaction(static function () use ($orderId, $actorId): void {
            $order = OrderLifecycle::lock($orderId);
            $quotation = Database::fetchOne('SELECT * FROM quotations WHERE order_id = :id FOR UPDATE', ['id' => $orderId]);
            $latest = $quotation === null ? null : Database::fetchOne(
                'SELECT * FROM quotation_revisions WHERE quotation_id = :id ORDER BY revision_no DESC LIMIT 1',
                ['id' => $quotation['id']]
            );
            if ($latest === null || $latest['sent_at'] !== null) {
                throw ValidationException::single('', 'There is no unsent draft to send.');
            }
            if ($quotation['status'] === 'accepted') {
                throw ValidationException::single('', 'The client has already accepted a quotation for this order.');
            }
            if (!in_array($order['status'], self::SENDABLE_FROM, true)) {
                throw ValidationException::single('', 'A quotation can only be sent before design work starts.');
            }
            if ($latest['valid_until'] !== null && $latest['valid_until'] < self::today()) {
                throw ValidationException::single('', 'This draft\'s validity date has passed. Create a new revision with a new date.');
            }
            Database::execute('UPDATE quotation_revisions SET sent_at = UTC_TIMESTAMP() WHERE id = :id AND sent_at IS NULL', ['id' => $latest['id']]);
            self::markSent($order, $quotation, (int) $latest['id'], $actorId);
        });
    }

    /**
     * Record the client's acceptance or rejection of the newest sent revision.
     * $evidence: method client_portal (the client clicked in their account) or staff_recorded
     * (staff noting a decision made by WhatsApp, phone, email or in person).
     *
     * @throws ValidationException|UploadException
     */
    public static function decide(int $orderId, int $revisionId, string $decision, array $evidence, int $actorId): void
    {
        if (!in_array($decision, ['accepted', 'rejected'], true)) {
            throw ValidationException::single('', 'Choose accept or reject.');
        }
        $isStaff = $evidence['method'] === 'staff_recorded';
        $errors = [];
        $channel = null;
        if ($isStaff) {
            $channel = Validators::oneOf($evidence['channel'] ?? null, ConsentService::CHANNELS);
            if ($channel === null) {
                $errors['decision_channel'] = 'Choose how the client told you.';
            }
        }
        $note = $isStaff ? Validators::text($evidence['note'] ?? null, 2000) : Validators::optionalText($evidence['note'] ?? null, 2000);
        if ($note === null && $isStaff) {
            $errors['decision_note'] = 'Note who decided and when, e.g. "Amina accepted on WhatsApp, 18 Dec".';
        } elseif ($note === false) {
            $errors['decision_note'] = 'The note can be up to 2,000 characters.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        self::expireDue($orderId);

        $stored = null;
        $upload = $evidence['upload'] ?? null;
        if ($isStaff && is_array($upload) && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $stored = FileStorage::store($upload, 'evidence', 'staff');
        }
        try {
            Database::transaction(static function () use ($orderId, $revisionId, $decision, $isStaff, $channel, $note, $stored, $evidence, $actorId): void {
                $order = OrderLifecycle::lock($orderId);
                $quotation = Database::fetchOne('SELECT * FROM quotations WHERE order_id = :id FOR UPDATE', ['id' => $orderId]);
                if ($quotation === null || $quotation['status'] !== 'sent') {
                    $reason = match ($quotation['status'] ?? null) {
                        'expired' => 'This quotation has expired. The studio needs to send a new revision.',
                        'accepted' => 'This quotation has already been accepted.',
                        'rejected' => 'This quotation was declined. The studio may send a new revision.',
                        default => 'There is no quotation waiting for a decision.',
                    };
                    throw ValidationException::single('', $reason);
                }
                $latest = Database::fetchOne(
                    'SELECT * FROM quotation_revisions WHERE quotation_id = :id AND sent_at IS NOT NULL ORDER BY revision_no DESC LIMIT 1',
                    ['id' => $quotation['id']]
                );
                // The decision must be about the exact revision the person was looking at.
                if ($latest === null || (int) $latest['id'] !== $revisionId) {
                    throw ValidationException::single('', 'A newer version of this quotation has been sent. Please review it before deciding.');
                }
                $evidenceFileId = null;
                if ($stored !== null) {
                    $evidenceFileId = Database::insert(
                        "INSERT INTO files (company_id, order_id, category, title, original_name, storage_path, mime_type, size_bytes, sha256, client_visible, uploaded_by)
                         VALUES (:company_id, :order_id, 'acceptance_evidence', 'Quotation decision evidence', :original_name, :storage_path, :mime_type, :size_bytes, :sha256, FALSE, :uploaded_by)",
                        ['company_id' => $order['company_id'], 'order_id' => $orderId, 'uploaded_by' => $actorId] + $stored
                    );
                }
                Database::insert(
                    'INSERT INTO quotation_decisions (quotation_id, revision_id, decision, method, channel, decided_by, note, evidence_file_id, ip_address, user_agent)
                     VALUES (:quotation_id, :revision_id, :decision, :method, :channel, :decided_by, :note, :evidence, :ip, :ua)',
                    ['quotation_id' => $quotation['id'], 'revision_id' => $revisionId, 'decision' => $decision,
                     'method' => $isStaff ? 'staff_recorded' : 'client_portal', 'channel' => $channel, 'decided_by' => $actorId,
                     'note' => $note ?: null, 'evidence' => $evidenceFileId,
                     'ip' => $isStaff ? null : (client_ip() ?: null), 'ua' => $isStaff ? null : (user_agent() ?: null)]
                );
                if ($decision === 'accepted') {
                    Database::execute(
                        "UPDATE quotations SET status = 'accepted', final_agreed_amount = :amount, decided_at = UTC_TIMESTAMP() WHERE id = :id",
                        ['amount' => $latest['amount'], 'id' => $quotation['id']]
                    );
                    Database::execute(
                        "UPDATE orders SET agreed_amount = :amount, agreed_source = 'quotation', agreed_at = UTC_TIMESTAMP() WHERE id = :id",
                        ['amount' => $latest['amount'], 'id' => $orderId]
                    );
                    $order['agreed_amount'] = $latest['amount'];
                    OrderLifecycle::record($order, 'awaiting_approval_payment', $actorId,
                        'Quotation revision ' . $latest['revision_no'] . ' accepted (' . money($latest['amount'], $quotation['currency']) . ')');
                } else {
                    Database::execute("UPDATE quotations SET status = 'rejected', decided_at = UTC_TIMESTAMP() WHERE id = :id", ['id' => $quotation['id']]);
                    OrderLifecycle::record($order, 'brief_under_review', $actorId, 'Quotation revision ' . $latest['revision_no'] . ' declined');
                }
                AuditLog::record('quotation.' . $decision, 'quotation', (int) $quotation['id'],
                    ['revision_no' => (int) $latest['revision_no'], 'method' => $isStaff ? 'staff_recorded' : 'client_portal'], $actorId);
            });
        } catch (Throwable $exception) {
            if ($stored !== null) {
                FileStorage::discard($stored['storage_path']);
            }
            throw $exception;
        }
    }

    /** Default validity date for a new revision. */
    public static function defaultValidUntil(): string
    {
        return (new DateTimeImmutable(self::today()))->modify('+' . self::DEFAULT_VALID_DAYS . ' days')->format('Y-m-d');
    }

    private static function markSent(array $order, array $quotation, int $revisionId, int $actorId): void
    {
        $revision = Database::fetchOne('SELECT revision_no, amount, valid_until FROM quotation_revisions WHERE id = :id', ['id' => $revisionId]);
        // initial_amount is written only by the first send (COALESCE keeps any earlier value).
        Database::execute(
            "UPDATE quotations SET status = 'sent', valid_until = :valid_until,
                    initial_amount = COALESCE(initial_amount, :amount), first_sent_at = COALESCE(first_sent_at, UTC_TIMESTAMP()), decided_at = NULL
             WHERE id = :id",
            ['valid_until' => $revision['valid_until'], 'amount' => $revision['amount'], 'id' => $quotation['id']]
        );
        OrderLifecycle::record($order, 'quotation_sent', $actorId,
            'Quotation revision ' . $revision['revision_no'] . ' sent (' . money($revision['amount'], $order['currency']) . ')');
        AuditLog::record('quotation.sent', 'quotation', (int) $quotation['id'], ['revision_no' => (int) $revision['revision_no']], $actorId);
        NotificationService::quotationSent((int) $order['id'], (int) $revision['revision_no'], (string) $revision['amount'], $revision['valid_until']);
    }

    /**
     * Either line items (description, quantity, unit price) whose totals add up to the amount,
     * or a single total amount with no lines.
     *
     * @return array{0: ?string, 1: list<array>}
     */
    private static function parseAmountAndLines(array $input, array &$errors): array
    {
        $descriptions = is_array($input['line_description'] ?? null) ? array_values($input['line_description']) : [];
        $quantities = is_array($input['line_quantity'] ?? null) ? array_values($input['line_quantity']) : [];
        $prices = is_array($input['line_unit_price'] ?? null) ? array_values($input['line_unit_price']) : [];
        $lines = [];
        $totalCents = 0;
        foreach ($descriptions as $index => $rawDescription) {
            $rawQuantity = $quantities[$index] ?? '';
            $rawPrice = $prices[$index] ?? '';
            if (!is_string($rawDescription) || !is_string($rawQuantity) || !is_string($rawPrice)) {
                continue;
            }
            if (trim($rawDescription) === '' && trim($rawQuantity) === '' && trim($rawPrice) === '') {
                continue;
            }
            $description = Validators::text($rawDescription, 255);
            $quantity = Validators::positiveInt(trim($rawQuantity) === '' ? '1' : $rawQuantity);
            $price = Validators::amount($rawPrice, true);
            if ($description === null || $quantity === null || $quantity > 1000000 || $price === null) {
                $errors['lines'] = 'Each line needs a description, a whole-number quantity and a unit price (e.g. 2500 or 2500.50).';
                continue;
            }
            $lineCents = amount_to_cents($price) * $quantity;
            $totalCents += $lineCents;
            $lines[] = ['description' => $description, 'quantity' => $quantity, 'unit_price' => $price, 'total' => cents_to_amount($lineCents)];
        }
        if (count($lines) > self::MAX_LINES) {
            $errors['lines'] = 'Up to ' . self::MAX_LINES . ' lines.';
        }
        if ($lines !== []) {
            return [cents_to_amount($totalCents), $lines];
        }
        $amount = Validators::amount($input['amount'] ?? null);
        if ($amount === null) {
            $errors['amount'] = 'Enter the total amount above zero, or fill in the line items.';
        }
        return [$amount, []];
    }

    private static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone((string) Config::get('app.timezone', 'Africa/Nairobi'))))->format('Y-m-d');
    }
}

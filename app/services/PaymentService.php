<?php

declare(strict_types=1);

/**
 * Manual payment recording (D-039). Payments are never edited or deleted: a mistake is voided
 * with a reason and recorded again. Automated sources (M-Pesa) can later insert rows with
 * their own `source` value and provider transaction id into the same table, so the history,
 * balances and receipts here keep working unchanged.
 */
final class PaymentService
{
    /**
     * @return int payment id
     * @throws ValidationException|UploadException
     */
    public static function record(int $orderId, array $input, ?array $proofUpload, int $actorId): int
    {
        $errors = [];
        $amount = Validators::amount($input['amount'] ?? null);
        if ($amount === null) {
            $errors['amount'] = 'Enter the amount received, above zero (e.g. 5000 or 5000.50).';
        }
        $paidOn = Validators::date($input['paid_on'] ?? null);
        if ($paidOn === null || $paidOn > self::today() || $paidOn < '2000-01-01') {
            $errors['paid_on'] = 'Enter the date the money was received; it cannot be in the future.';
        }
        $method = Validators::oneOf($input['method'] ?? null, array_keys(Payment::METHODS));
        if ($method === null) {
            $errors['method'] = 'Choose how the client paid.';
        }
        // M-Pesa codes and bank references are compared case-insensitively, so store them upper-case.
        $reference = Validators::optionalText($input['reference'] ?? null, 100);
        if ($reference === false) {
            $errors['reference'] = 'The reference can be up to 100 characters.';
            $reference = null;
        } elseif ($reference !== null) {
            $reference = strtoupper(preg_replace('/\s+/', '', $reference) ?? '');
        }
        if ($method !== null && $reference === null && in_array($method, Payment::NEEDS_REFERENCE, true)) {
            $errors['reference'] = $method === 'mpesa_manual' ? 'Enter the M-Pesa transaction code, e.g. SLK4H7XYZ2.' : 'Enter the reference or cheque number.';
        }
        if ($method === 'mpesa_manual' && $reference !== null && preg_match('/^[A-Z0-9]{8,12}$/', $reference) !== 1) {
            $errors['reference'] = 'An M-Pesa code is 8 to 12 letters and numbers, e.g. SLK4H7XYZ2.';
        }
        $notes = Validators::optionalText($input['notes'] ?? null, 1000);
        if ($notes === false) {
            $errors['notes'] = 'Notes can be up to 1,000 characters.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $stored = null;
        if (is_array($proofUpload) && (int) ($proofUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $stored = FileStorage::store($proofUpload, 'payments', 'staff');
        }
        try {
            return Database::transaction(static function () use ($orderId, $amount, $paidOn, $method, $reference, $notes, $stored, $input, $actorId): int {
                $order = OrderLifecycle::lock($orderId);
                $summary = Payment::summary($orderId);
                // Paying more than is owed is allowed (it becomes credit, D-039) but must be deliberate.
                if ($summary['balance'] !== null && amount_to_cents($amount) > amount_to_cents($summary['balance'])
                    && ($input['confirm_overpayment'] ?? '') !== '1') {
                    throw ValidationException::single('confirm_overpayment',
                        'This is more than the ' . money($summary['balance'], $order['currency']) . ' still owed. Tick the box to record it anyway; the extra will show as credit.');
                }
                $proofId = null;
                if ($stored !== null) {
                    $proofId = Database::insert(
                        "INSERT INTO files (company_id, order_id, category, title, original_name, storage_path, mime_type, size_bytes, sha256, client_visible, uploaded_by)
                         VALUES (:company_id, :order_id, 'payment_proof', 'Payment proof', :original_name, :storage_path, :mime_type, :size_bytes, :sha256, FALSE, :uploaded_by)",
                        ['company_id' => $order['company_id'], 'order_id' => $orderId, 'uploaded_by' => $actorId] + $stored
                    );
                }
                try {
                    $paymentId = Database::insert(
                        "INSERT INTO payments (order_id, company_id, amount, currency, paid_on, method, reference, source, notes, proof_file_id, recorded_by)
                         VALUES (:order_id, :company_id, :amount, :currency, :paid_on, :method, :reference, 'manual', :notes, :proof, :recorded_by)",
                        ['order_id' => $orderId, 'company_id' => $order['company_id'], 'amount' => $amount, 'currency' => $order['currency'],
                         'paid_on' => $paidOn, 'method' => $method, 'reference' => $reference, 'notes' => $notes, 'proof' => $proofId,
                         'recorded_by' => $actorId]
                    );
                } catch (PDOException $exception) {
                    if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                        throw $exception;
                    }
                    $existing = Database::fetchOne(
                        "SELECT id, order_id, created_at FROM payments WHERE method = :method AND reference = :reference AND status = 'confirmed'",
                        ['method' => $method, 'reference' => $reference]
                    );
                    throw ValidationException::single('reference', 'This reference is already recorded'
                        . ($existing !== null ? ' on receipt ' . Payment::receiptNumber($existing) . ' (order ' . Order::reference((int) $existing['order_id']) . ')' : '')
                        . '. If that record is wrong, void it first.');
                }
                AuditLog::record('payment.recorded', 'payment', $paymentId,
                    ['order_id' => $orderId, 'amount' => $amount, 'method' => $method], $actorId);
                NotificationService::paymentRecorded($paymentId);
                return $paymentId;
            });
        } catch (Throwable $exception) {
            if ($stored !== null) {
                FileStorage::discard($stored['storage_path']);
            }
            throw $exception;
        }
    }

    /** @throws ValidationException */
    public static function void(int $paymentId, int $orderId, mixed $reason, int $actorId): void
    {
        $reasonText = Validators::text($reason, 500);
        if ($reasonText === null) {
            throw ValidationException::single('void_reason', 'Explain why this payment is being voided (up to 500 characters).');
        }
        Database::transaction(static function () use ($paymentId, $orderId, $reasonText, $actorId): void {
            $payment = Database::fetchOne('SELECT id, status FROM payments WHERE id = :id AND order_id = :order_id FOR UPDATE',
                ['id' => $paymentId, 'order_id' => $orderId]);
            if ($payment === null || $payment['status'] !== 'confirmed') {
                throw ValidationException::single('', 'This payment cannot be voided (it may already be voided).');
            }
            Database::execute(
                "UPDATE payments SET status = 'voided', voided_at = UTC_TIMESTAMP(), voided_by = :actor, void_reason = :reason WHERE id = :id",
                ['actor' => $actorId, 'reason' => $reasonText, 'id' => $paymentId]
            );
            AuditLog::record('payment.voided', 'payment', $paymentId, ['order_id' => $orderId, 'reason' => $reasonText], $actorId);
        });
    }

    public static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone((string) Config::get('app.timezone', 'Africa/Nairobi'))))->format('Y-m-d');
    }
}

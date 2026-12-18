<?php

declare(strict_types=1);

/** Printing specifications per order. A change is a new version; earlier versions are kept. */
final class PrintSpecService
{
    /** @throws ValidationException */
    public static function record(int $orderId, array $input, int $actorId): int
    {
        $errors = [];
        $text = static function (string $field, int $max) use ($input, &$errors): ?string {
            $value = Validators::optionalText($input[$field] ?? null, $max);
            if ($value === false) {
                $errors[$field] = 'Up to ' . $max . ' characters.';
                return null;
            }
            return $value;
        };
        $size = $text('finished_size', 100);
        $material = $text('material', 150);
        $colour = $text('colour_mode', 60);
        $finish = $text('finish', 150);
        $notes = $text('spec_notes', 5000);
        $sides = ($input['sides'] ?? '') === '' ? null : Validators::oneOf($input['sides'], ['single', 'double']);
        if (($input['sides'] ?? '') !== '' && $sides === null) {
            $errors['sides'] = 'Choose single or double-sided.';
        }
        $quantity = null;
        if (($input['spec_quantity'] ?? '') !== '') {
            $quantity = Validators::positiveInt($input['spec_quantity']);
            if ($quantity === null || $quantity > 10000000) {
                $errors['spec_quantity'] = 'Enter a whole number.';
            }
        }
        $bleed = null;
        if (($input['bleed_mm'] ?? '') !== '') {
            $bleed = is_string($input['bleed_mm']) && preg_match('/^\d{1,2}(\.\d)?$/', trim($input['bleed_mm'])) === 1 ? trim($input['bleed_mm']) : null;
            if ($bleed === null) {
                $errors['bleed_mm'] = 'Enter millimetres, e.g. 3 or 2.5.';
            }
        }
        if ($errors === [] && $size === null && $material === null && $colour === null && $finish === null && $notes === null && $sides === null && $quantity === null && $bleed === null) {
            $errors['finished_size'] = 'Fill in at least one specification.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return Database::transaction(static function () use ($orderId, $size, $material, $colour, $sides, $finish, $quantity, $bleed, $notes, $actorId): int {
            OrderLifecycle::lock($orderId);
            $version = 1 + (int) Database::fetchValue('SELECT COALESCE(MAX(version_no), 0) FROM order_print_specs WHERE order_id = :id', ['id' => $orderId]);
            $specId = Database::insert(
                'INSERT INTO order_print_specs (order_id, version_no, finished_size, material, colour_mode, sides, finish, quantity, bleed_mm, notes, recorded_by)
                 VALUES (:order_id, :version_no, :size, :material, :colour, :sides, :finish, :quantity, :bleed, :notes, :recorded_by)',
                ['order_id' => $orderId, 'version_no' => $version, 'size' => $size, 'material' => $material, 'colour' => $colour,
                 'sides' => $sides, 'finish' => $finish, 'quantity' => $quantity, 'bleed' => $bleed, 'notes' => $notes, 'recorded_by' => $actorId]
            );
            AuditLog::record('order.print_spec_recorded', 'order', $orderId, ['version_no' => $version], $actorId);
            return $specId;
        });
    }

    /** All versions, newest first. */
    public static function forOrder(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT s.*, u.name AS recorded_by_name FROM order_print_specs s JOIN users u ON u.id = s.recorded_by
             WHERE s.order_id = :id ORDER BY s.version_no DESC',
            ['id' => $orderId]
        );
    }
}

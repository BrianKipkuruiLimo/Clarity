<?php

declare(strict_types=1);

/** Products and services clients can order or ask a quotation for (D-039). */
final class Catalog
{
    private const ITEM_COLUMNS = 'i.id, i.category_id, i.name, i.slug, i.description, i.pricing_type, i.unit_label, i.min_quantity,
        c.name AS category_name, c.slug AS category_slug, pr.amount AS price, pr.currency';

    private const ITEM_FROM = 'FROM catalog_items i
        JOIN catalog_categories c ON c.id = i.category_id
        LEFT JOIN catalog_prices pr ON pr.current_item_id = i.id';

    /** Active categories, each with its active items. */
    public static function categoriesWithItems(): array
    {
        $categories = Database::fetchAll(
            'SELECT id, name, slug, description FROM catalog_categories WHERE active = TRUE ORDER BY sort_order, name'
        );
        $items = Database::fetchAll(
            'SELECT ' . self::ITEM_COLUMNS . ' ' . self::ITEM_FROM . '
             WHERE i.active = TRUE AND c.active = TRUE ORDER BY i.sort_order, i.name'
        );
        foreach ($categories as &$category) {
            $category['items'] = array_values(array_filter($items, static fn (array $item): bool => (int) $item['category_id'] === (int) $category['id']));
        }
        unset($category);
        return array_values(array_filter($categories, static fn (array $category): bool => $category['items'] !== []));
    }

    /** An orderable (active) item, or null. */
    public static function activeItem(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::ITEM_COLUMNS . ' ' . self::ITEM_FROM . ' WHERE i.id = :id AND i.active = TRUE AND c.active = TRUE',
            ['id' => $id]
        );
    }

    /** Active specification questions for an item, with choices decoded. */
    public static function specifications(int $itemId): array
    {
        $rows = Database::fetchAll(
            'SELECT id, label, field_type, choices, required, help_text FROM catalog_specifications
             WHERE item_id = :item_id AND active = TRUE ORDER BY sort_order, id',
            ['item_id' => $itemId]
        );
        foreach ($rows as &$row) {
            $row['choices'] = $row['choices'] === null ? [] : (json_decode((string) $row['choices'], true) ?: []);
        }
        unset($row);
        return $rows;
    }

    /**
     * Whether the item can be ordered directly at a set price. A fixed item with no current
     * price (a data-entry gap) falls back to a quotation request rather than a zero total.
     */
    public static function isDirectOrderable(array $item): bool
    {
        return $item['pricing_type'] === 'fixed' && $item['price'] !== null;
    }

    /** Price text for display, e.g. "KES 2,500.00 per pack of 100" or "From KES 8,000.00". */
    public static function priceLabel(array $item): string
    {
        return match (true) {
            $item['pricing_type'] === 'negotiated', $item['price'] === null => 'Price on quotation',
            $item['pricing_type'] === 'indicative' => 'From ' . money($item['price']),
            default => money($item['price']) . ' per ' . $item['unit_label'],
        };
    }
}

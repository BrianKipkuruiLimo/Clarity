<?php

declare(strict_types=1);

/**
 * Catalog management (D-039, D-050), for the Super Administrator and designers with
 * manage_catalog. Nothing is deleted: categories, items and questions are retired by marking
 * them inactive, and price changes add a dated row so the price history is kept. Orders keep
 * their own snapshot of names, prices and answers, so edits here never change past orders.
 */
final class CatalogService
{
    public const PRICING_TYPES = [
        'fixed' => 'Fixed: price shown, clients can order directly',
        'indicative' => 'Indicative: "from" price, a quotation confirms it',
        'negotiated' => 'Negotiated: quotation only, no price shown',
    ];
    public const FIELD_TYPES = ['text' => 'Short text', 'number' => 'Whole number', 'boolean' => 'Yes/no tick box', 'choice' => 'Choice from a list'];

    /** @throws ValidationException */
    public static function saveCategory(?int $categoryId, array $input, int $actorId): int
    {
        $errors = [];
        $name = Validators::text($input['name'] ?? null, 150);
        if ($name === null) {
            $errors['name'] = 'Enter a name (up to 150 characters).';
        }
        $description = Validators::optionalText($input['description'] ?? null, 1000);
        if ($description === false) {
            $errors['description'] = 'The description can be up to 1,000 characters.';
        }
        $sort = self::sortOrder($input, $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $active = ($input['active'] ?? '') === '1' ? 1 : 0;
        if ($categoryId === null) {
            $id = Database::insert(
                'INSERT INTO catalog_categories (name, slug, description, sort_order, active) VALUES (:name, :slug, :description, :sort, TRUE)',
                ['name' => $name, 'slug' => self::uniqueSlug('catalog_categories', $name), 'description' => $description ?: null, 'sort' => $sort]
            );
            AuditLog::record('catalog.category_created', 'catalog_category', $id, ['name' => $name], $actorId);
            return $id;
        }
        $changed = Database::execute(
            'UPDATE catalog_categories SET name = :name, description = :description, sort_order = :sort, active = :active WHERE id = :id',
            ['name' => $name, 'description' => $description ?: null, 'sort' => $sort, 'active' => $active, 'id' => $categoryId]
        );
        if ($changed === 0 && !Database::fetchValue('SELECT 1 FROM catalog_categories WHERE id = :id', ['id' => $categoryId])) {
            throw ValidationException::single('', 'That category no longer exists.');
        }
        AuditLog::record('catalog.category_updated', 'catalog_category', $categoryId, ['active' => (bool) $active], $actorId);
        return $categoryId;
    }

    /**
     * Create or update an item. A new fixed or indicative item takes its first price here; later
     * price changes go through setPrice() so they are dated.
     *
     * @throws ValidationException
     */
    public static function saveItem(?int $itemId, array $input, int $actorId): int
    {
        $errors = [];
        $categoryId = Validators::positiveInt($input['category_id'] ?? null);
        if ($categoryId === null || !Database::fetchValue('SELECT 1 FROM catalog_categories WHERE id = :id', ['id' => $categoryId])) {
            $errors['category_id'] = 'Choose a category.';
        }
        $name = Validators::text($input['name'] ?? null, 180);
        if ($name === null) {
            $errors['name'] = 'Enter a name (up to 180 characters).';
        }
        $description = Validators::optionalText($input['description'] ?? null, 5000);
        if ($description === false) {
            $errors['description'] = 'The description can be up to 5,000 characters.';
        }
        $pricingType = Validators::oneOf($input['pricing_type'] ?? null, array_keys(self::PRICING_TYPES));
        if ($pricingType === null) {
            $errors['pricing_type'] = 'Choose how this item is priced.';
        }
        $unit = Validators::text($input['unit_label'] ?? null, 40);
        if ($unit === null) {
            $errors['unit_label'] = 'Say what one unit is, e.g. "item", "pack of 100" (up to 40 characters).';
        }
        $minQuantity = Validators::positiveInt($input['min_quantity'] ?? null);
        if ($minQuantity === null || $minQuantity > 100000) {
            $errors['min_quantity'] = 'Enter a minimum quantity of at least 1.';
        }
        $sort = self::sortOrder($input, $errors);
        $price = null;
        if ($itemId === null && $pricingType !== null && $pricingType !== 'negotiated') {
            $price = Validators::amount($input['price'] ?? null, false);
            if ($price === null) {
                $errors['price'] = $pricingType === 'fixed' ? 'A fixed-price item needs its price.' : 'Enter the starting ("from") price.';
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $values = ['category_id' => $categoryId, 'name' => $name, 'description' => $description ?: null, 'pricing_type' => $pricingType,
                   'unit_label' => $unit, 'min_quantity' => $minQuantity, 'sort' => $sort];
        return Database::transaction(static function () use ($itemId, $values, $price, $input, $actorId): int {
            if ($itemId === null) {
                $id = Database::insert(
                    'INSERT INTO catalog_items (category_id, name, slug, description, pricing_type, unit_label, min_quantity, sort_order, active)
                     VALUES (:category_id, :name, :slug, :description, :pricing_type, :unit_label, :min_quantity, :sort, TRUE)',
                    $values + ['slug' => self::uniqueSlug('catalog_items', (string) $values['name'])]
                );
                if ($price !== null) {
                    Database::execute('INSERT INTO catalog_prices (item_id, amount, created_by) VALUES (:item_id, :amount, :created_by)',
                        ['item_id' => $id, 'amount' => $price, 'created_by' => $actorId]);
                }
                AuditLog::record('catalog.item_created', 'catalog_item', $id, ['name' => $values['name'], 'price' => $price], $actorId);
                return $id;
            }
            if (!Database::fetchValue('SELECT 1 FROM catalog_items WHERE id = :id FOR UPDATE', ['id' => $itemId])) {
                throw ValidationException::single('', 'That item no longer exists.');
            }
            Database::execute(
                'UPDATE catalog_items SET category_id = :category_id, name = :name, description = :description, pricing_type = :pricing_type,
                        unit_label = :unit_label, min_quantity = :min_quantity, sort_order = :sort, active = :active
                 WHERE id = :id',
                $values + ['active' => ($input['active'] ?? '') === '1' ? 1 : 0, 'id' => $itemId]
            );
            AuditLog::record('catalog.item_updated', 'catalog_item', $itemId, ['pricing_type' => $values['pricing_type']], $actorId);
            return $itemId;
        });
    }

    /**
     * Change an item's price from now on. The current price row is closed and a new one added,
     * so the full price history stays. An empty amount removes the price (for negotiated items).
     *
     * @throws ValidationException
     */
    public static function setPrice(int $itemId, mixed $amountInput, int $actorId): void
    {
        $remove = !is_string($amountInput) || trim($amountInput) === '';
        $amount = $remove ? null : Validators::amount($amountInput, false);
        if (!$remove && $amount === null) {
            throw ValidationException::single('new_price', 'Enter a price above zero, e.g. 2500 or 2500.50.');
        }
        Database::transaction(static function () use ($itemId, $amount, $remove, $actorId): void {
            $item = Database::fetchOne('SELECT id, pricing_type FROM catalog_items WHERE id = :id FOR UPDATE', ['id' => $itemId]);
            if ($item === null) {
                throw ValidationException::single('', 'That item no longer exists.');
            }
            if ($remove && $item['pricing_type'] !== 'negotiated') {
                throw ValidationException::single('new_price', 'Fixed and indicative items need a price. Change the pricing type to negotiated to remove it.');
            }
            $current = Database::fetchOne('SELECT id, amount FROM catalog_prices WHERE current_item_id = :id', ['id' => $itemId]);
            if ($current !== null && $amount !== null && amount_to_cents((string) $current['amount']) === amount_to_cents($amount)) {
                throw ValidationException::single('new_price', 'That is already the current price.');
            }
            if ($current !== null) {
                Database::execute('UPDATE catalog_prices SET effective_to = UTC_TIMESTAMP() WHERE id = :id', ['id' => $current['id']]);
            }
            if ($amount !== null) {
                Database::execute('INSERT INTO catalog_prices (item_id, amount, created_by) VALUES (:item_id, :amount, :created_by)',
                    ['item_id' => $itemId, 'amount' => $amount, 'created_by' => $actorId]);
            }
            AuditLog::record('catalog.price_changed', 'catalog_item', $itemId, ['from' => $current['amount'] ?? null, 'to' => $amount], $actorId);
        });
    }

    /** @throws ValidationException */
    public static function saveSpecification(int $itemId, ?int $specId, array $input, int $actorId): void
    {
        $errors = [];
        $label = Validators::text($input['label'] ?? null, 150);
        if ($label === null) {
            $errors['spec_label'] = 'Enter the question (up to 150 characters).';
        }
        $type = Validators::oneOf($input['field_type'] ?? null, array_keys(self::FIELD_TYPES));
        if ($type === null) {
            $errors['field_type'] = 'Choose the kind of answer.';
        }
        $help = Validators::optionalText($input['help_text'] ?? null, 255);
        if ($help === false) {
            $errors['help_text'] = 'The help text can be up to 255 characters.';
        }
        $choices = null;
        if ($type === 'choice') {
            $lines = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', (string) ($input['choices'] ?? '')) ?: []), static fn (string $line): bool => $line !== '')));
            if (count($lines) < 2 || count($lines) > 30 || max(array_map('text_length', $lines) ?: [0]) > 100) {
                $errors['choices'] = 'List 2 to 30 options, one per line, each up to 100 characters.';
            }
            $choices = json_encode($lines, JSON_UNESCAPED_UNICODE);
        }
        $sort = self::sortOrder($input, $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $values = ['label' => $label, 'field_type' => $type, 'choices' => $choices, 'required' => ($input['required'] ?? '') === '1' ? 1 : 0,
                   'help' => $help ?: null, 'sort' => $sort];
        if ($specId === null) {
            if (!Database::fetchValue('SELECT 1 FROM catalog_items WHERE id = :id', ['id' => $itemId])) {
                throw ValidationException::single('', 'That item no longer exists.');
            }
            $id = Database::insert(
                'INSERT INTO catalog_specifications (item_id, label, field_type, choices, required, help_text, sort_order, active)
                 VALUES (:item_id, :label, :field_type, :choices, :required, :help, :sort, TRUE)',
                $values + ['item_id' => $itemId]
            );
            AuditLog::record('catalog.specification_created', 'catalog_item', $itemId, ['specification_id' => $id], $actorId);
            return;
        }
        $changed = Database::execute(
            'UPDATE catalog_specifications SET label = :label, field_type = :field_type, choices = :choices, required = :required,
                    help_text = :help, sort_order = :sort, active = :active
             WHERE id = :id AND item_id = :item_id',
            $values + ['active' => ($input['active'] ?? '') === '1' ? 1 : 0, 'id' => $specId, 'item_id' => $itemId]
        );
        if ($changed === 0 && !Database::fetchValue('SELECT 1 FROM catalog_specifications WHERE id = :id AND item_id = :item_id', ['id' => $specId, 'item_id' => $itemId])) {
            throw ValidationException::single('', 'That question no longer exists.');
        }
        AuditLog::record('catalog.specification_updated', 'catalog_item', $itemId, ['specification_id' => $specId], $actorId);
    }

    /** Every category and item, including retired ones, for the management screen. */
    public static function adminTree(): array
    {
        $categories = Database::fetchAll('SELECT * FROM catalog_categories ORDER BY sort_order, name');
        $items = Database::fetchAll(
            'SELECT i.*, pr.amount AS price, (SELECT COUNT(*) FROM order_items oi WHERE oi.catalog_item_id = i.id) AS times_ordered
             FROM catalog_items i LEFT JOIN catalog_prices pr ON pr.current_item_id = i.id ORDER BY i.sort_order, i.name'
        );
        foreach ($categories as &$category) {
            $category['items'] = array_values(array_filter($items, static fn (array $item): bool => (int) $item['category_id'] === (int) $category['id']));
        }
        unset($category);
        return $categories;
    }

    public static function item(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT i.*, c.name AS category_name, pr.amount AS price FROM catalog_items i
             JOIN catalog_categories c ON c.id = i.category_id LEFT JOIN catalog_prices pr ON pr.current_item_id = i.id WHERE i.id = :id',
            ['id' => $id]
        );
    }

    public static function priceHistory(int $itemId): array
    {
        return Database::fetchAll(
            'SELECT p.*, u.name AS created_by_name FROM catalog_prices p LEFT JOIN users u ON u.id = p.created_by
             WHERE p.item_id = :id ORDER BY p.effective_from DESC, p.id DESC',
            ['id' => $itemId]
        );
    }

    public static function allSpecifications(int $itemId): array
    {
        $rows = Database::fetchAll('SELECT * FROM catalog_specifications WHERE item_id = :id ORDER BY active DESC, sort_order, id', ['id' => $itemId]);
        foreach ($rows as &$row) {
            $row['choices'] = $row['choices'] === null ? [] : (json_decode((string) $row['choices'], true) ?: []);
        }
        unset($row);
        return $rows;
    }

    private static function sortOrder(array $input, array &$errors): int
    {
        $sort = Validators::integer(($input['sort_order'] ?? '') === '' ? '0' : $input['sort_order']);
        if ($sort === null || $sort < 0 || $sort > 9999) {
            $errors['sort_order'] = 'Order must be a number from 0 to 9999.';
            return 0;
        }
        return $sort;
    }

    /** $table is one of two fixed table names, never user input. */
    private static function uniqueSlug(string $table, string $name): string
    {
        $table = $table === 'catalog_items' ? 'catalog_items' : 'catalog_categories';
        $base = Validators::slug($name, 170);
        $slug = $base;
        for ($suffix = 2; Database::fetchValue("SELECT 1 FROM {$table} WHERE slug = :slug", ['slug' => $slug]); $suffix++) {
            $slug = $base . '-' . $suffix;
        }
        return $slug;
    }
}

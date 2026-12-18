<?php

declare(strict_types=1);

/** Submitting direct orders and quotation requests from the order desk (D-039, D-044). */
final class OrderService
{
    public const MAX_QUANTITY = 100000;

    /**
     * Validate and save an order or quotation request.
     *
     * @param array      $input       the submitted form ($_POST)
     * @param array|null $uploads     the 'files' entry from $_FILES
     * @param array|null $clientUser  signed-in client (Auth::user()), or null for a guest enquiry
     * @param array|null $onBehalf    staff entering the order for a client (D-050):
     *                                ['company_id' => int, 'client_user_id' => ?int, 'staff_id' => int]
     * @return array{order_id: int, order_type: string}
     * @throws ValidationException|UploadException
     */
    public static function submit(array $input, ?array $uploads, ?array $clientUser, ?array $onBehalf = null): array
    {
        $errors = [];
        $isStaffEntry = $onBehalf !== null;

        // ---- What is being ordered -------------------------------------------------------
        $item = null;
        if (($input['item_id'] ?? '') !== '') {
            $itemId = Validators::positiveInt($input['item_id']);
            $item = $itemId === null ? null : Catalog::activeItem($itemId);
            if ($item === null) {
                throw ValidationException::single('', 'This service is no longer available. Please choose another from the catalog.');
            }
        }
        $wantsDirect = ($input['order_type'] ?? '') === 'direct';
        if ($wantsDirect && ($item === null || !Catalog::isDirectOrderable($item))) {
            $errors[''] = 'This service needs a quotation; it cannot be ordered at a set price.';
        }
        if ($wantsDirect && $clientUser === null && !$isStaffEntry) {
            // D-044: only signed-in clients place direct orders; guests send quotation requests.
            $errors[''] = 'Please sign in to place a direct order, or send a quotation request instead.';
        }
        $orderType = $wantsDirect ? 'direct' : 'quotation';

        $title = $item !== null
            ? $item['name']
            : Validators::text($input['title'] ?? null, 255);
        if ($title === null) {
            $errors['title'] = 'Say briefly what you need (up to 255 characters).';
        }
        $brief = Validators::text($input['brief'] ?? null, 10000);
        if ($brief === null) {
            $errors['brief'] = 'Describe what you need (up to 10,000 characters): purpose, audience, sizes, deadline and anything else we should know.';
        }

        $quantity = 1;
        $specificationAnswers = [];
        if ($item !== null) {
            $quantity = Validators::positiveInt($input['quantity'] ?? null) ?? 0;
            if ($quantity < (int) $item['min_quantity'] || $quantity > self::MAX_QUANTITY) {
                $errors['quantity'] = 'Enter a quantity from ' . (int) $item['min_quantity'] . ' to ' . number_format(self::MAX_QUANTITY) . '.';
            }
            $specificationAnswers = self::validateSpecifications((int) $item['id'], is_array($input['spec'] ?? null) ? $input['spec'] : [], $errors);
        }

        $referenceProjectId = null;
        if (($input['reference_project_id'] ?? '') !== '') {
            $referenceProjectId = Validators::positiveInt($input['reference_project_id']);
            // Only a project currently in the public gallery can be referenced (D-012).
            if ($referenceProjectId === null || !Project::isPublic($referenceProjectId)) {
                $referenceProjectId = null;
                $errors['reference_project_id'] = 'The project you referenced is no longer in the gallery. Remove it or choose another.';
            }
        }

        // ---- Who is ordering --------------------------------------------------------------
        $guest = ($clientUser === null && !$isStaffEntry) ? self::validateGuest($input, $errors) : null;

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        // Files are checked and stored only once the form itself is valid, so a mistake in the
        // form does not leave orphaned files behind.
        $stored = [];
        try {
            $policy = $isStaffEntry ? 'staff' : 'client';
            foreach (FileStorage::uploadsFrom($uploads, $policy) as $upload) {
                $stored[] = FileStorage::store($upload, 'orders', $policy);
            }
            $result = Database::transaction(static function () use ($clientUser, $guest, $onBehalf, $item, $orderType, $title, $brief, $quantity, $specificationAnswers, $referenceProjectId, $stored): array {
                [$companyId, $userId, $source] = match (true) {
                    $onBehalf !== null => [(int) $onBehalf['company_id'], $onBehalf['client_user_id'], 'staff'],
                    $clientUser !== null => [(int) $clientUser['company_id'], (int) $clientUser['id'], 'client_account'],
                    default => [...self::createGuestRecords($guest), 'guest_enquiry'],
                };
                // The account responsible for writing the records: the staff member when entering on a client's behalf.
                $actorId = $onBehalf !== null ? (int) $onBehalf['staff_id'] : $userId;

                $unitPrice = null;
                $lineTotal = null;
                if ($orderType === 'direct') {
                    // Re-read the price inside the transaction so the snapshot matches what is current now.
                    $unitPrice = (string) Database::fetchValue('SELECT amount FROM catalog_prices WHERE current_item_id = :id', ['id' => $item['id']]);
                    $lineTotal = cents_to_amount(amount_to_cents($unitPrice) * $quantity);
                }

                $orderId = Database::insert(
                    "INSERT INTO orders (company_id, client_user_id, reference_project_id, source, order_type, status, title, brief,
                                         agreed_amount, agreed_source, agreed_at, created_by)
                     VALUES (:company_id, :client_user_id, :reference_project_id, :source, :order_type, 'order_received', :title, :brief,
                             :agreed_amount, :agreed_source, :agreed_at, :created_by)",
                    [
                        'created_by' => $onBehalf !== null ? $actorId : null,
                        'company_id' => $companyId, 'client_user_id' => $userId, 'reference_project_id' => $referenceProjectId,
                        'source' => $source, 'order_type' => $orderType, 'title' => $title, 'brief' => $brief,
                        // A direct order at a fixed catalog price is agreed when placed (D-039).
                        'agreed_amount' => $lineTotal, 'agreed_source' => $lineTotal === null ? null : 'catalog_fixed',
                        'agreed_at' => $lineTotal === null ? null : gmdate('Y-m-d H:i:s'),
                    ]
                );
                if ($item !== null) {
                    Database::execute(
                        'INSERT INTO order_items (order_id, catalog_item_id, item_name, pricing_type, quantity, unit_price, line_total, specifications)
                         VALUES (:order_id, :catalog_item_id, :item_name, :pricing_type, :quantity, :unit_price, :line_total, :specifications)',
                        [
                            'order_id' => $orderId, 'catalog_item_id' => $item['id'],
                            'item_name' => $item['name'] . ' (' . $item['unit_label'] . ')', 'pricing_type' => $item['pricing_type'],
                            'quantity' => $quantity, 'unit_price' => $unitPrice ?: null, 'line_total' => $lineTotal,
                            'specifications' => $specificationAnswers === [] ? null : json_encode($specificationAnswers, JSON_UNESCAPED_UNICODE),
                        ]
                    );
                }
                Database::execute(
                    "INSERT INTO order_status_history (order_id, from_status, to_status, changed_by, note)
                     VALUES (:order_id, NULL, 'order_received', :changed_by, :note)",
                    ['order_id' => $orderId, 'changed_by' => $actorId,
                     'note' => match ($source) { 'guest_enquiry' => 'Submitted online by a visitor without an account', 'staff' => 'Entered by the studio on the client\'s behalf', default => 'Submitted online' }]
                );
                foreach ($stored as $file) {
                    Database::insert(
                        "INSERT INTO files (company_id, order_id, category, original_name, storage_path, mime_type, size_bytes, sha256, client_visible, uploaded_by)
                         VALUES (:company_id, :order_id, 'reference', :original_name, :storage_path, :mime_type, :size_bytes, :sha256, TRUE, :uploaded_by)",
                        ['company_id' => $companyId, 'order_id' => $orderId, 'uploaded_by' => $actorId] + $file
                    );
                }
                NotificationService::orderReceived($orderId);
                AuditLog::record('order.submitted', 'order', $orderId,
                    ['order_type' => $orderType, 'source' => $source, 'files' => count($stored)], $actorId);
                return ['order_id' => $orderId, 'order_type' => $orderType];
            });
        } catch (Throwable $exception) {
            foreach ($stored as $file) {
                FileStorage::discard($file['storage_path']);
            }
            throw $exception;
        }
        return $result;
    }

    /** @return list<array{label: string, value: string}> answers snapshotted with the order */
    private static function validateSpecifications(int $itemId, array $submitted, array &$errors): array
    {
        $answers = [];
        foreach (Catalog::specifications($itemId) as $specification) {
            $key = 'spec_' . $specification['id'];
            $raw = $submitted[$specification['id']] ?? null;
            $raw = is_string($raw) ? trim($raw) : null;
            $value = null;
            switch ($specification['field_type']) {
                case 'boolean':
                    // A checkbox: unticked simply means "No".
                    $value = $raw === '1' ? 'Yes' : 'No';
                    break;
                case 'number':
                    if ($raw !== null && $raw !== '') {
                        $number = Validators::integer($raw);
                        if ($number === null || $number < 0 || $number > 1000000000) {
                            $errors[$key] = 'Enter a whole number.';
                            continue 2;
                        }
                        $value = (string) $number;
                    }
                    break;
                case 'choice':
                    if ($raw !== null && $raw !== '') {
                        $value = Validators::oneOf($raw, $specification['choices']);
                        if ($value === null) {
                            $errors[$key] = 'Choose one of the options.';
                            continue 2;
                        }
                    }
                    break;
                default:
                    $text = Validators::optionalText($raw, 500);
                    if ($text === false) {
                        $errors[$key] = 'Up to 500 characters.';
                        continue 2;
                    }
                    $value = $text;
            }
            if ($value === null) {
                if ($specification['required']) {
                    $errors[$key] = 'This is required.';
                }
                continue;
            }
            $answers[] = ['label' => $specification['label'], 'value' => $value];
        }
        return $answers;
    }

    /** @return array{name: string, company: string, phone: string, email: ?string} */
    private static function validateGuest(array $input, array &$errors): array
    {
        $name = Validators::text($input['contact_name'] ?? null, 150);
        if ($name === null) {
            $errors['contact_name'] = 'Enter your name.';
        }
        $company = Validators::text($input['company_name'] ?? null, 150);
        if ($company === null) {
            $errors['company_name'] = 'Enter your company or business name. If it is just you, enter your own name.';
        }
        $phone = Validators::phone($input['phone'] ?? null);
        if ($phone === null) {
            $errors['phone'] = 'Enter a phone number we can reach you on, e.g. 0712 345 678.';
        }
        $email = null;
        $emailInput = trim((string) ($input['email'] ?? ''));
        if ($emailInput !== '') {
            $email = Validators::email($emailInput);
            if ($email === null) {
                $errors['email'] = 'Enter a valid email address, or leave it blank.';
            }
        }
        return ['name' => (string) $name, 'company' => (string) $company, 'phone' => (string) $phone, 'email' => $email];
    }

    /**
     * D-044: a guest enquiry creates an unverified company and a pending client account.
     * If the phone or email already belongs to an account, no second account is created and the
     * order is not attached to the existing one either (anyone could type someone else's number).
     * Staff see the match on the order and merge it after confirming who the visitor is. The
     * visitor sees the same confirmation either way, so the form does not reveal who has an account.
     *
     * @return array{0: int, 1: ?int} company id and user id (null when contact details matched an account)
     */
    private static function createGuestRecords(array $guest): array
    {
        $companyId = Database::insert(
            "INSERT INTO companies (name, contact_name, email, phone, status) VALUES (:name, :contact_name, :email, :phone, 'unverified')",
            ['name' => $guest['company'], 'contact_name' => $guest['name'], 'email' => $guest['email'], 'phone' => $guest['phone']]
        );
        $taken = User::phoneTaken($guest['phone']) || ($guest['email'] !== null && User::emailTaken($guest['email']));
        if ($taken) {
            return [$companyId, null];
        }
        $userId = Database::insert(
            "INSERT INTO users (company_id, name, email, phone, role, status) VALUES (:company_id, :name, :email, :phone, 'client', 'pending')",
            ['company_id' => $companyId, 'name' => $guest['name'], 'email' => $guest['email'], 'phone' => $guest['phone']]
        );
        AuditLog::record('user.created', 'user', $userId, ['role' => 'client', 'company_id' => $companyId, 'via' => 'guest_enquiry'], $userId);
        return [$companyId, $userId];
    }
}

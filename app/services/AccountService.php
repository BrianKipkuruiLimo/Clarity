<?php

declare(strict_types=1);

/** Creating client and designer accounts and changing their status (Super Administrator only). */
final class AccountService
{
    /**
     * Create a client company and its single login (D-003). Staff-created companies are verified.
     *
     * @return int new user id
     * @throws ValidationException
     */
    public static function createClient(array $input, int $actorId): int
    {
        $errors = [];
        $companyName = Validators::text($input['company_name'] ?? null, 150);
        if ($companyName === null) {
            $errors['company_name'] = 'Enter the company or client name (up to 150 characters).';
        }
        $contactName = Validators::text($input['contact_name'] ?? null, 150);
        if ($contactName === null) {
            $errors['contact_name'] = 'Enter the contact person\'s name (up to 150 characters).';
        }
        $address = Validators::optionalText($input['address'] ?? null, 500);
        if ($address === false) {
            $errors['address'] = 'The address can be up to 500 characters.';
        }
        [$email, $phone] = self::validateContact($input, $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return self::insertSafely(static function () use ($companyName, $contactName, $email, $phone, $address, $actorId): int {
            $companyId = Database::insert(
                "INSERT INTO companies (name, contact_name, email, phone, address, status, verified_at, verified_by)
                 VALUES (:name, :contact_name, :email, :phone, :address, 'active', UTC_TIMESTAMP(), :verified_by)",
                ['name' => $companyName, 'contact_name' => $contactName, 'email' => $email, 'phone' => $phone,
                 'address' => $address ?: null, 'verified_by' => $actorId]
            );
            $userId = Database::insert(
                "INSERT INTO users (company_id, name, email, phone, role, status, created_by)
                 VALUES (:company_id, :name, :email, :phone, 'client', 'pending', :created_by)",
                ['company_id' => $companyId, 'name' => $contactName, 'email' => $email, 'phone' => $phone, 'created_by' => $actorId]
            );
            AuditLog::record('user.created', 'user', $userId, ['role' => 'client', 'company_id' => $companyId]);
            return $userId;
        });
    }

    /**
     * @return int new user id
     * @throws ValidationException
     */
    public static function createDesigner(array $input, int $actorId): int
    {
        $errors = [];
        $name = Validators::text($input['name'] ?? null, 150);
        if ($name === null) {
            $errors['name'] = 'Enter the designer\'s name (up to 150 characters).';
        }
        [$email, $phone] = self::validateContact($input, $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return self::insertSafely(static function () use ($name, $email, $phone, $actorId): int {
            $userId = Database::insert(
                "INSERT INTO users (company_id, name, email, phone, role, status, created_by)
                 VALUES (:company_id, :name, :email, :phone, 'designer', 'pending', :created_by)",
                ['company_id' => Company::studioId(), 'name' => $name, 'email' => $email, 'phone' => $phone, 'created_by' => $actorId]
            );
            AuditLog::record('user.created', 'user', $userId, ['role' => 'designer']);
            return $userId;
        });
    }

    /** Disable an account: signs it out everywhere and cancels any open access code. */
    public static function disable(int $userId, int $actorId): void
    {
        $user = self::changeableUser($userId, $actorId);
        Database::transaction(static function () use ($user): void {
            Database::execute(
                "UPDATE users SET status = 'disabled', session_version = session_version + 1 WHERE id = :id",
                ['id' => $user['id']]
            );
            AccessCodeService::revokeOpenCodes((int) $user['id']);
            AuditLog::record('user.disabled', 'user', (int) $user['id'], ['previous_status' => $user['status']]);
        });
    }

    /** Re-enable an account. It returns to pending if no password was ever set. */
    public static function enable(int $userId, int $actorId): void
    {
        $user = self::changeableUser($userId, $actorId);
        $newStatus = $user['password_hash'] === null ? 'pending' : 'active';
        Database::execute('UPDATE users SET status = :status WHERE id = :id', ['status' => $newStatus, 'id' => $user['id']]);
        AuditLog::record('user.enabled', 'user', (int) $user['id'], ['new_status' => $newStatus]);
    }

    /**
     * Replace a designer's permissions with exactly $permissions, logging each grant and revocation.
     *
     * @param list<string> $permissions
     * @return array{granted: list<string>, revoked: list<string>}
     */
    public static function setPermissions(int $designerId, array $permissions, int $actorId): array
    {
        $designer = User::find($designerId);
        if ($designer === null || $designer['role'] !== 'designer') {
            throw ValidationException::single('', 'Permissions can only be given to designer accounts.');
        }
        $wanted = array_values(array_unique(array_filter($permissions, static fn ($p): bool => is_string($p) && Permissions::isValid($p))));

        return Database::transaction(static function () use ($designerId, $wanted, $actorId): array {
            $current = array_column(Database::fetchAll(
                'SELECT permission FROM user_permissions WHERE user_id = :user_id FOR UPDATE',
                ['user_id' => $designerId]
            ), 'permission');
            $granted = array_values(array_diff($wanted, $current));
            $revoked = array_values(array_diff($current, $wanted));

            foreach ($granted as $permission) {
                Database::execute(
                    'INSERT INTO user_permissions (user_id, permission, granted_by) VALUES (:user_id, :permission, :granted_by)',
                    ['user_id' => $designerId, 'permission' => $permission, 'granted_by' => $actorId]
                );
                AuditLog::record('permission.granted', 'user', $designerId, ['permission' => $permission]);
            }
            foreach ($revoked as $permission) {
                Database::execute(
                    'DELETE FROM user_permissions WHERE user_id = :user_id AND permission = :permission',
                    ['user_id' => $designerId, 'permission' => $permission]
                );
                AuditLog::record('permission.revoked', 'user', $designerId, ['permission' => $permission]);
            }
            return ['granted' => $granted, 'revoked' => $revoked];
        });
    }

    /**
     * Correct a client company's details and its sign-in contact (Super Administrator only).
     * The company keeps its own contact fields; the account's email and phone are what the
     * client signs in with, so they are kept in step.
     *
     * @throws ValidationException
     */
    public static function updateClient(int $companyId, array $input, int $actorId): void
    {
        $company = Company::find($companyId);
        if ($company === null || (bool) $company['is_studio']) {
            throw ValidationException::single('', 'That client no longer exists.');
        }
        $account = Database::fetchOne("SELECT id FROM users WHERE company_id = :id AND role = 'client'", ['id' => $companyId]);
        $errors = [];
        $companyName = Validators::text($input['company_name'] ?? null, 150);
        if ($companyName === null) {
            $errors['company_name'] = 'Enter the company or client name (up to 150 characters).';
        }
        $contactName = Validators::text($input['contact_name'] ?? null, 150);
        if ($contactName === null) {
            $errors['contact_name'] = 'Enter the contact person\'s name (up to 150 characters).';
        }
        $address = Validators::optionalText($input['address'] ?? null, 500);
        if ($address === false) {
            $errors['address'] = 'The address can be up to 500 characters.';
        }
        [$email, $phone] = self::validateContact($input, $errors, $account === null ? null : (int) $account['id']);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        self::insertSafely(static function () use ($companyId, $account, $companyName, $contactName, $address, $email, $phone, $actorId): int {
            Database::execute(
                'UPDATE companies SET name = :name, contact_name = :contact_name, email = :email, phone = :phone, address = :address WHERE id = :id',
                ['name' => $companyName, 'contact_name' => $contactName, 'email' => $email, 'phone' => $phone, 'address' => $address ?: null, 'id' => $companyId]
            );
            if ($account !== null) {
                Database::execute(
                    'UPDATE users SET name = :name, email = :email, phone = :phone WHERE id = :id',
                    ['name' => $contactName, 'email' => $email, 'phone' => $phone, 'id' => $account['id']]
                );
            }
            AuditLog::record('company.updated', 'company', $companyId, [], $actorId);
            return $companyId;
        });
    }

    /** @throws ValidationException */
    public static function updateDesigner(int $userId, array $input, int $actorId): void
    {
        $user = User::find($userId);
        if ($user === null || $user['role'] !== 'designer') {
            throw ValidationException::single('', 'That designer no longer exists.');
        }
        $errors = [];
        $name = Validators::text($input['name'] ?? null, 150);
        if ($name === null) {
            $errors['name'] = 'Enter the designer\'s name (up to 150 characters).';
        }
        [$email, $phone] = self::validateContact($input, $errors, $userId);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        self::insertSafely(static function () use ($userId, $name, $email, $phone, $actorId): int {
            Database::execute('UPDATE users SET name = :name, email = :email, phone = :phone WHERE id = :id',
                ['name' => $name, 'email' => $email, 'phone' => $phone, 'id' => $userId]);
            AuditLog::record('user.updated', 'user', $userId, [], $actorId);
            return $userId;
        });
    }

    /** @return array{0: ?string, 1: ?string} normalised email and phone */
    private static function validateContact(array $input, array &$errors, ?int $exceptUserId = null): array
    {
        $emailInput = trim((string) ($input['email'] ?? ''));
        $phoneInput = trim((string) ($input['phone'] ?? ''));
        $email = $emailInput === '' ? null : Validators::email($emailInput);
        $phone = $phoneInput === '' ? null : Validators::phone($phoneInput);

        if ($emailInput !== '' && $email === null) {
            $errors['email'] = 'Enter a valid email address.';
        } elseif ($email !== null && User::emailTaken($email, $exceptUserId)) {
            $errors['email'] = 'Another account already uses this email address.';
        }
        if ($phoneInput !== '' && $phone === null) {
            $errors['phone'] = 'Enter a valid phone number, e.g. 0712 345 678 or +44 20 7946 0958.';
        } elseif ($phone !== null && User::phoneTaken($phone, $exceptUserId)) {
            $errors['phone'] = 'Another account already uses this phone number.';
        }
        if ($emailInput === '' && $phoneInput === '') {
            $errors['email'] = 'Enter an email address, a phone number, or both.';
        }
        return [$email, $phone];
    }

    private static function changeableUser(int $userId, int $actorId): array
    {
        $user = User::find($userId);
        if ($user === null) {
            throw ValidationException::single('', 'That account no longer exists.');
        }
        if ($user['role'] === 'super_admin' || $userId === $actorId) {
            throw ValidationException::single('', 'The Super Administrator account cannot be disabled here.');
        }
        return $user;
    }

    /** Run an insert transaction, turning a duplicate email/phone race into a form error. */
    private static function insertSafely(callable $callback): int
    {
        try {
            return Database::transaction($callback);
        } catch (PDOException $exception) {
            // 1062 = duplicate key: another request took the same email or phone after our check.
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::single('email', 'Another account already uses this email address or phone number.');
            }
            throw $exception;
        }
    }
}

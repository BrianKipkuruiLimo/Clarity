-- Repeatable first-studio and Super Administrator seed.
-- Preferred alternative: php bin/create-super-admin.php (prompts and hashes the password for you).
-- Set these variables in the same MySQL session before sourcing this file.
-- The password value must be a PHP password_hash() result, never plaintext.
-- Required: @seed_admin_name, @seed_admin_email, @seed_admin_password_hash.
-- Optional: @seed_admin_phone.

DROP TEMPORARY TABLE IF EXISTS clarity_seed_admin_input;
CREATE TEMPORARY TABLE clarity_seed_admin_input (
    admin_name VARCHAR(150) NOT NULL,
    admin_email VARCHAR(255) NOT NULL,
    admin_phone VARCHAR(32) NULL,
    admin_password_hash VARCHAR(255) NOT NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO clarity_seed_admin_input (
    admin_name,
    admin_email,
    admin_phone,
    admin_password_hash
)
VALUES (
    @seed_admin_name,
    @seed_admin_email,
    @seed_admin_phone,
    @seed_admin_password_hash
);

INSERT INTO companies (name, is_studio, email)
SELECT 'Clarity Media Studio', TRUE, seed_input.admin_email
FROM clarity_seed_admin_input AS seed_input
WHERE NOT EXISTS (
    SELECT 1 FROM companies WHERE is_studio = TRUE
);

SELECT MIN(id) INTO @clarity_studio_id
FROM companies
WHERE is_studio = TRUE;

INSERT INTO users (
    company_id,
    name,
    email,
    phone,
    password_hash,
    role,
    status,
    password_changed_at
)
SELECT
    @clarity_studio_id,
    seed_input.admin_name,
    LOWER(seed_input.admin_email),
    seed_input.admin_phone,
    seed_input.admin_password_hash,
    'super_admin',
    'active',
    UTC_TIMESTAMP()
FROM clarity_seed_admin_input AS seed_input
WHERE @clarity_studio_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1
      FROM users AS existing_user
      WHERE existing_user.email = LOWER(seed_input.admin_email)
         OR (
             seed_input.admin_phone IS NOT NULL
             AND existing_user.phone = seed_input.admin_phone
         )
  );

SELECT
    seeded_user.id,
    seeded_user.company_id,
    seeded_user.name,
    seeded_user.email,
    seeded_user.phone,
    seeded_user.role,
    seeded_user.status
FROM users AS seeded_user
JOIN clarity_seed_admin_input AS seed_input
  ON LOWER(seed_input.admin_email) = seeded_user.email;

DROP TEMPORARY TABLE clarity_seed_admin_input;

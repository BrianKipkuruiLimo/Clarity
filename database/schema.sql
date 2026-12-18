-- Clarity Media Place: V1 MySQL 8.0 schema (baseline 0001).
--
-- Apply once to a new, empty database:
--   mysql --default-character-set=utf8mb4 -u <user> -p clarity_media_place < database/schema.sql
-- Later changes go in database/migrations/ and are recorded in schema_migrations.
--
-- Conventions
-- * All DATETIME values are UTC (D-017). The application sets time_zone = '+00:00' per connection.
-- * Records that carry history are never deleted. Foreign keys therefore use the default RESTRICT
--   action, so an accidental DELETE fails instead of silently erasing orders, payments or files
--   (AGENTS.md section 4). Accounts are disabled, catalog items deactivated, files soft-deleted.
-- * Money is DECIMAL(12,2) with an ISO currency code (KES by default).
-- * Several tables use a STORED generated column plus a UNIQUE key to enforce
--   "at most one active row" rules in the database itself.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ---------------------------------------------------------------------------------------------
-- Companies and accounts
-- ---------------------------------------------------------------------------------------------

CREATE TABLE companies (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    is_studio BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'TRUE only for the studio operating this installation',
    contact_name VARCHAR(150) NULL,
    email VARCHAR(255) NULL,
    phone VARCHAR(32) NULL COMMENT 'E.164',
    address VARCHAR(500) NULL,
    status ENUM('unverified','active','archived') NOT NULL DEFAULT 'active'
        COMMENT 'unverified = created from a guest enquiry; staff have not yet confirmed the contact',
    verified_at DATETIME NULL,
    verified_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    studio_marker TINYINT GENERATED ALWAYS AS (IF(is_studio, 1, NULL)) STORED COMMENT 'Allows exactly one studio row',
    PRIMARY KEY (id),
    UNIQUE KEY uq_companies_single_studio (studio_marker),
    KEY idx_companies_status_name (status, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The studio and its client companies';

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL COMMENT 'Studio company for staff; client company for clients',
    name VARCHAR(150) NOT NULL,
    email VARCHAR(255) NULL COMMENT 'Lower-case login email',
    phone VARCHAR(32) NULL COMMENT 'E.164',
    password_hash VARCHAR(255) NULL COMMENT 'password_hash() output; NULL until the first password is set',
    role ENUM('super_admin','designer','client') NOT NULL,
    status ENUM('pending','active','disabled','locked') NOT NULL DEFAULT 'pending',
    session_version INT UNSIGNED NOT NULL DEFAULT 1
        COMMENT 'Incremented to sign the account out everywhere (password set/reset, disable, role change)',
    password_changed_at DATETIME NULL,
    last_login_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    client_company_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(role = 'client', company_id, NULL)) STORED
        COMMENT 'Enforces one client account per company (D-003)',
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_phone (phone),
    UNIQUE KEY uq_users_one_client_per_company (client_company_id),
    KEY idx_users_company (company_id),
    KEY idx_users_role_status (role, status),
    CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT chk_users_contact CHECK (email IS NOT NULL OR phone IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Super Administrator, designer and client accounts';

ALTER TABLE companies
    ADD CONSTRAINT fk_companies_verified_by FOREIGN KEY (verified_by) REFERENCES users (id);

CREATE TABLE user_permissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL COMMENT 'Designer account',
    permission ENUM('manage_orders','manage_quotations','manage_payments','upload_files',
                    'review_download_requests','manage_catalog','moderate_reviews') NOT NULL
        COMMENT 'Keep in step with app/core/Permissions.php (D-036)',
    granted_by BIGINT UNSIGNED NOT NULL,
    granted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_permission (user_id, permission),
    CONSTRAINT fk_permissions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_permissions_granted_by FOREIGN KEY (granted_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Current designer grants. Grant and revoke history is kept in audit_log';

CREATE TABLE otp_codes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    purpose ENUM('onboarding','recovery') NOT NULL,
    code_hash CHAR(64) NOT NULL COMMENT 'HMAC-SHA256 of the code keyed with APP_KEY; the code itself is never stored',
    issued_by BIGINT UNSIGNED NULL COMMENT 'Administrator who issued it; NULL only for command-line recovery',
    issue_reason VARCHAR(255) NULL,
    sms_status ENUM('not_sent','sent','failed') NOT NULL DEFAULT 'not_sent',
    expires_at DATETIME NOT NULL,
    attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    consumed_at DATETIME NULL,
    revoked_at DATETIME NULL COMMENT 'Set when a newer code is issued or the account is disabled',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_otp_user_open (user_id, consumed_at, revoked_at, expires_at),
    CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_otp_issued_by FOREIGN KEY (issued_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Administrator-issued access codes (D-034, D-035)';

CREATE TABLE rate_limits (
    bucket_key CHAR(64) NOT NULL COMMENT 'SHA-256 of action and identifier',
    hits INT UNSIGNED NOT NULL,
    window_started_at DATETIME NOT NULL,
    PRIMARY KEY (bucket_key),
    KEY idx_rate_limits_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Attempt counters for login, access codes and enquiries';

CREATE TABLE audit_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_user_id BIGINT UNSIGNED NULL COMMENT 'NULL for command-line or system actions',
    action VARCHAR(64) NOT NULL COMMENT 'e.g. permission.granted, payment.voided, consent.withdrawn',
    entity_type VARCHAR(40) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    details JSON NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_entity (entity_type, entity_id, created_at),
    KEY idx_audit_actor (actor_user_id, created_at),
    KEY idx_audit_action (action, created_at),
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Append-only log of security-sensitive actions';

-- ---------------------------------------------------------------------------------------------
-- Catalog (D-024, D-039)
-- ---------------------------------------------------------------------------------------------

CREATE TABLE catalog_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(180) NOT NULL,
    description VARCHAR(1000) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id),
    UNIQUE KEY uq_catalog_category_slug (slug),
    KEY idx_catalog_category_active_sort (active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Catalog categories';

CREATE TABLE catalog_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(180) NOT NULL,
    slug VARCHAR(200) NOT NULL,
    description TEXT NULL,
    pricing_type ENUM('fixed','indicative','negotiated') NOT NULL
        COMMENT 'fixed: price shown, orderable directly; indicative: "from" price, quotation; negotiated: quotation only',
    unit_label VARCHAR(40) NOT NULL DEFAULT 'item' COMMENT 'What one quantity means, e.g. "pack of 100"',
    min_quantity INT UNSIGNED NOT NULL DEFAULT 1,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_catalog_item_slug (slug),
    KEY idx_catalog_item_category (category_id, active, sort_order),
    CONSTRAINT fk_catalog_item_category FOREIGN KEY (category_id) REFERENCES catalog_categories (id),
    CONSTRAINT chk_catalog_item_min_quantity CHECK (min_quantity >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Creative products and services';

CREATE TABLE catalog_prices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL COMMENT 'Unit price (fixed) or starting price (indicative)',
    currency CHAR(3) NOT NULL DEFAULT 'KES',
    effective_from DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    effective_to DATETIME NULL COMMENT 'NULL for the current price',
    created_by BIGINT UNSIGNED NULL,
    current_item_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(effective_to IS NULL, item_id, NULL)) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_catalog_price_one_current (current_item_id),
    KEY idx_catalog_price_item (item_id, effective_from),
    CONSTRAINT fk_catalog_price_item FOREIGN KEY (item_id) REFERENCES catalog_items (id),
    CONSTRAINT fk_catalog_price_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT chk_catalog_price_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Price history; negotiated items have no price rows';

CREATE TABLE catalog_specifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    label VARCHAR(150) NOT NULL,
    field_type ENUM('text','number','boolean','choice') NOT NULL DEFAULT 'text',
    choices JSON NULL COMMENT 'Array of option strings for choice fields',
    required BOOLEAN NOT NULL DEFAULT FALSE,
    help_text VARCHAR(255) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    active BOOLEAN NOT NULL DEFAULT TRUE COMMENT 'Retired fields stay so old orders still make sense',
    PRIMARY KEY (id),
    KEY idx_catalog_spec_item (item_id, active, sort_order),
    CONSTRAINT fk_catalog_spec_item FOREIGN KEY (item_id) REFERENCES catalog_items (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Questions asked when ordering an item';

-- ---------------------------------------------------------------------------------------------
-- Projects and public gallery
-- ---------------------------------------------------------------------------------------------

CREATE TABLE gallery_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(120) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_gallery_category_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Branding, graphic design, artwork, printing, ...';

CREATE TABLE projects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL COMMENT 'Client company that owns the work',
    gallery_category_id BIGINT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    summary VARCHAR(500) NULL COMMENT 'Short public description',
    case_study TEXT NULL COMMENT 'Public case-study text (plain text)',
    completed_on DATE NULL,
    gallery_status ENUM('private','published') NOT NULL DEFAULT 'private'
        COMMENT 'Published only with active client consent (D-041); history in audit_log',
    published_at DATETIME NULL,
    published_by BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_projects_slug (slug),
    UNIQUE KEY uq_projects_id_company (id, company_id),
    KEY idx_projects_company (company_id),
    KEY idx_projects_gallery (gallery_status, published_at),
    KEY idx_projects_category (gallery_category_id),
    CONSTRAINT fk_projects_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_projects_category FOREIGN KEY (gallery_category_id) REFERENCES gallery_categories (id),
    CONSTRAINT fk_projects_published_by FOREIGN KEY (published_by) REFERENCES users (id),
    CONSTRAINT fk_projects_created_by FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Client projects; the unit shown in the gallery';

CREATE TABLE project_specifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    project_id BIGINT UNSIGNED NOT NULL,
    label VARCHAR(100) NOT NULL COMMENT 'e.g. Paper',
    value VARCHAR(255) NOT NULL COMMENT 'e.g. 350gsm matte',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_project_spec_project (project_id, sort_order),
    CONSTRAINT fk_project_spec_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Public specifications shown on a case study';

-- ---------------------------------------------------------------------------------------------
-- Orders
-- ---------------------------------------------------------------------------------------------

CREATE TABLE orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    client_user_id BIGINT UNSIGNED NULL COMMENT 'Account that submitted it, including pending guest accounts',
    project_id BIGINT UNSIGNED NULL COMMENT 'Project record holding this work',
    reference_project_id BIGINT UNSIGNED NULL COMMENT 'Published project chosen with Reference This Project (D-012)',
    assigned_designer_id BIGINT UNSIGNED NULL COMMENT 'Informational only; all designers can view all orders',
    source ENUM('client_account','guest_enquiry','staff') NOT NULL,
    order_type ENUM('direct','quotation') NOT NULL,
    status ENUM('order_received','brief_under_review','quotation_sent','awaiting_approval_payment',
                'design_in_progress','draft_submitted','revision_requested','client_approval',
                'production_printing','completed_delivered') NOT NULL DEFAULT 'order_received'
        COMMENT 'Approved V1 lifecycle (D-010)',
    title VARCHAR(255) NOT NULL,
    brief TEXT NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'KES',
    agreed_amount DECIMAL(12,2) NULL
        COMMENT 'Final agreed price: the fixed-price item total, or the accepted quotation amount',
    agreed_source ENUM('catalog_fixed','quotation') NULL,
    agreed_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL COMMENT 'Staff member, when entered on the client''s behalf',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_id_company (id, company_id),
    KEY idx_orders_company_status (company_id, status),
    KEY idx_orders_status_created (status, created_at),
    KEY idx_orders_project (project_id),
    KEY idx_orders_reference_project (reference_project_id),
    KEY idx_orders_assigned (assigned_designer_id),
    CONSTRAINT fk_orders_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_orders_client FOREIGN KEY (client_user_id) REFERENCES users (id),
    CONSTRAINT fk_orders_project FOREIGN KEY (project_id) REFERENCES projects (id),
    CONSTRAINT fk_orders_reference FOREIGN KEY (reference_project_id) REFERENCES projects (id),
    CONSTRAINT fk_orders_assigned FOREIGN KEY (assigned_designer_id) REFERENCES users (id),
    CONSTRAINT fk_orders_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT chk_orders_agreed_amount CHECK (agreed_amount IS NULL OR agreed_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Direct orders and quotation requests';

CREATE TABLE order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    catalog_item_id BIGINT UNSIGNED NULL,
    item_name VARCHAR(180) NOT NULL COMMENT 'Snapshot, so later catalog edits do not change history',
    pricing_type ENUM('fixed','indicative','negotiated') NOT NULL COMMENT 'Snapshot at order time',
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    unit_price DECIMAL(12,2) NULL COMMENT 'Snapshot of the fixed price; NULL when not yet agreed',
    line_total DECIMAL(12,2) NULL,
    specifications JSON NULL COMMENT 'Answers as [{"label": ..., "value": ...}], snapshotted',
    notes VARCHAR(1000) NULL,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    KEY idx_order_items_catalog (catalog_item_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders (id),
    CONSTRAINT fk_order_items_catalog FOREIGN KEY (catalog_item_id) REFERENCES catalog_items (id),
    CONSTRAINT chk_order_items_quantity CHECK (quantity >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Order line items with specifications and quantities';

CREATE TABLE order_status_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    from_status ENUM('order_received','brief_under_review','quotation_sent','awaiting_approval_payment',
                     'design_in_progress','draft_submitted','revision_requested','client_approval',
                     'production_printing','completed_delivered') NULL COMMENT 'NULL for the first entry',
    to_status ENUM('order_received','brief_under_review','quotation_sent','awaiting_approval_payment',
                   'design_in_progress','draft_submitted','revision_requested','client_approval',
                   'production_printing','completed_delivered') NOT NULL,
    changed_by BIGINT UNSIGNED NULL COMMENT 'Responsible account',
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    note VARCHAR(1000) NULL,
    PRIMARY KEY (id),
    KEY idx_status_history_order (order_id, changed_at),
    CONSTRAINT fk_status_history_order FOREIGN KEY (order_id) REFERENCES orders (id),
    CONSTRAINT fk_status_history_user FOREIGN KEY (changed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Traceable lifecycle history: time and responsible account';

CREATE TABLE order_notes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    note_type ENUM('instruction','agreement','decision','general') NOT NULL DEFAULT 'general',
    channel ENUM('whatsapp','phone','email','in_person','other') NULL COMMENT 'Where the conversation happened',
    body TEXT NOT NULL,
    client_visible BOOLEAN NOT NULL DEFAULT TRUE,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_order_notes_order (order_id, created_at),
    CONSTRAINT fk_order_notes_order FOREIGN KEY (order_id) REFERENCES orders (id),
    CONSTRAINT fk_order_notes_created_by FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Staff-recorded instructions, agreements and decisions from off-platform conversations; never edited';

-- ---------------------------------------------------------------------------------------------
-- Files (briefs, references, drafts, final artwork, print files, brand assets, evidence)
-- ---------------------------------------------------------------------------------------------

CREATE TABLE files (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL COMMENT 'Client company the file belongs to; drives access control',
    order_id BIGINT UNSIGNED NULL,
    project_id BIGINT UNSIGNED NULL,
    category ENUM('brand_asset','brief','reference','draft','final_artwork','print_file','gallery_image',
                  'payment_proof','acceptance_evidence','consent_evidence') NOT NULL,
    title VARCHAR(255) NULL COMMENT 'Human label, e.g. "Primary logo"',
    version_of_id BIGINT UNSIGNED NULL COMMENT 'First version of this file; NULL when this row is version 1',
    version_no INT UNSIGNED NOT NULL DEFAULT 1,
    original_name VARCHAR(255) NOT NULL,
    storage_path VARCHAR(255) NOT NULL COMMENT 'Relative path under private storage; never a public URL',
    mime_type VARCHAR(127) NOT NULL COMMENT 'Detected by the server, not the browser',
    size_bytes BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    client_visible BOOLEAN NOT NULL DEFAULT TRUE COMMENT 'Listed in the client history (downloads still go through requests)',
    note VARCHAR(1000) NULL,
    uploaded_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL COMMENT 'Soft delete by the Super Administrator; the stored file is kept',
    deleted_by BIGINT UNSIGNED NULL,
    delete_reason VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_files_storage_path (storage_path),
    UNIQUE KEY uq_files_version (version_of_id, version_no),
    KEY idx_files_company_category (company_id, category),
    KEY idx_files_order_category (order_id, category),
    KEY idx_files_project_category (project_id, category),
    CONSTRAINT fk_files_company FOREIGN KEY (company_id) REFERENCES companies (id),
    -- ON UPDATE CASCADE: when a visitor's enquiry is merged into an existing client (D-050), moving the order
    -- moves its files with it. Order ids never change.
    CONSTRAINT fk_files_order_company FOREIGN KEY (order_id, company_id) REFERENCES orders (id, company_id) ON UPDATE CASCADE,
    CONSTRAINT fk_files_project_company FOREIGN KEY (project_id, company_id) REFERENCES projects (id, company_id),
    CONSTRAINT fk_files_version_of FOREIGN KEY (version_of_id) REFERENCES files (id),
    CONSTRAINT fk_files_uploaded_by FOREIGN KEY (uploaded_by) REFERENCES users (id),
    CONSTRAINT fk_files_deleted_by FOREIGN KEY (deleted_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Private file records; every upload is a new immutable version';

CREATE TABLE project_images (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    project_id BIGINT UNSIGNED NOT NULL,
    file_id BIGINT UNSIGNED NOT NULL,
    alt_text VARCHAR(255) NOT NULL,
    caption VARCHAR(255) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Lowest is the cover image',
    PRIMARY KEY (id),
    UNIQUE KEY uq_project_images_file (file_id),
    KEY idx_project_images_project (project_id, sort_order),
    CONSTRAINT fk_project_images_project FOREIGN KEY (project_id) REFERENCES projects (id),
    CONSTRAINT fk_project_images_file FOREIGN KEY (file_id) REFERENCES files (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Gallery images; served only while the project is published with active consent';

CREATE TABLE order_print_specs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    order_item_id BIGINT UNSIGNED NULL,
    version_no INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'A change is a new row; earlier versions are kept',
    finished_size VARCHAR(100) NULL COMMENT 'e.g. A5, 85 x 55 mm',
    material VARCHAR(150) NULL COMMENT 'Paper or substrate, e.g. 350gsm matte art card',
    colour_mode VARCHAR(60) NULL COMMENT 'e.g. CMYK, CMYK + Pantone 186C',
    sides ENUM('single','double') NULL,
    finish VARCHAR(150) NULL COMMENT 'e.g. matte lamination, spot UV',
    quantity INT UNSIGNED NULL,
    bleed_mm DECIMAL(4,1) NULL,
    notes TEXT NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_print_specs_order (order_id, created_at),
    CONSTRAINT fk_print_specs_order FOREIGN KEY (order_id) REFERENCES orders (id),
    CONSTRAINT fk_print_specs_item FOREIGN KEY (order_item_id) REFERENCES order_items (id),
    CONSTRAINT fk_print_specs_recorded_by FOREIGN KEY (recorded_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Versioned printing specifications per order';

-- ---------------------------------------------------------------------------------------------
-- Quotations (D-038)
-- ---------------------------------------------------------------------------------------------

CREATE TABLE quotations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    status ENUM('draft','sent','accepted','rejected','expired') NOT NULL DEFAULT 'draft',
    currency CHAR(3) NOT NULL DEFAULT 'KES',
    initial_amount DECIMAL(12,2) NULL COMMENT 'Amount of the first revision sent to the client; written once',
    final_agreed_amount DECIMAL(12,2) NULL COMMENT 'Amount of the accepted revision',
    valid_until DATE NULL COMMENT 'Validity of the latest sent revision',
    first_sent_at DATETIME NULL,
    decided_at DATETIME NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_quotations_order (order_id) COMMENT 'One quotation per order; changes are revisions',
    KEY idx_quotations_status (status, valid_until),
    CONSTRAINT fk_quotations_order FOREIGN KEY (order_id) REFERENCES orders (id),
    CONSTRAINT fk_quotations_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT chk_quotations_amounts CHECK ((initial_amount IS NULL OR initial_amount >= 0)
                                          AND (final_agreed_amount IS NULL OR final_agreed_amount >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Quotation per order';

CREATE TABLE quotation_revisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    quotation_id BIGINT UNSIGNED NOT NULL,
    revision_no INT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    line_items JSON NULL COMMENT '[{"description", "quantity", "unit_price", "total"}]',
    scope_notes TEXT NULL,
    valid_until DATE NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_quotation_revision (quotation_id, revision_no),
    CONSTRAINT fk_revision_quotation FOREIGN KEY (quotation_id) REFERENCES quotations (id),
    CONSTRAINT fk_revision_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT chk_revision_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Immutable numbered quotation revisions';

CREATE TABLE quotation_decisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    quotation_id BIGINT UNSIGNED NOT NULL,
    revision_id BIGINT UNSIGNED NOT NULL COMMENT 'The exact revision accepted or rejected',
    decision ENUM('accepted','rejected') NOT NULL,
    method ENUM('client_portal','staff_recorded') NOT NULL,
    channel ENUM('whatsapp','phone','email','in_person','other') NULL COMMENT 'For staff-recorded decisions',
    decided_by BIGINT UNSIGNED NOT NULL COMMENT 'Client who clicked, or staff member who recorded it',
    note TEXT NULL,
    evidence_file_id BIGINT UNSIGNED NULL COMMENT 'e.g. screenshot of a WhatsApp approval',
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_quotation_decisions_quotation (quotation_id, created_at),
    CONSTRAINT fk_decision_quotation FOREIGN KEY (quotation_id) REFERENCES quotations (id),
    CONSTRAINT fk_decision_revision FOREIGN KEY (revision_id) REFERENCES quotation_revisions (id),
    CONSTRAINT fk_decision_decided_by FOREIGN KEY (decided_by) REFERENCES users (id),
    CONSTRAINT fk_decision_evidence FOREIGN KEY (evidence_file_id) REFERENCES files (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Acceptance and rejection evidence';

-- ---------------------------------------------------------------------------------------------
-- Payments (D-039 payments section; M-Pesa deferred per D-013)
-- ---------------------------------------------------------------------------------------------

CREATE TABLE payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Also the receipt sequence: RCP-<year>-<id>',
    order_id BIGINT UNSIGNED NOT NULL,
    company_id BIGINT UNSIGNED NOT NULL COMMENT 'Must match the order''s company (enforced by composite FK)',
    amount DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'KES',
    paid_on DATE NOT NULL,
    method ENUM('cash','mpesa_manual','bank_transfer','cheque','card','other') NOT NULL,
    reference VARCHAR(100) NULL COMMENT 'M-Pesa code, bank reference, cheque number',
    source ENUM('manual') NOT NULL DEFAULT 'manual'
        COMMENT 'How the record was created. A future M-Pesa integration adds a value here, not a new table',
    provider_transaction_id VARCHAR(100) NULL COMMENT 'Reserved for automated integrations',
    provider_payload JSON NULL COMMENT 'Reserved: raw provider callback for automated integrations',
    status ENUM('confirmed','voided') NOT NULL DEFAULT 'confirmed',
    notes VARCHAR(1000) NULL,
    proof_file_id BIGINT UNSIGNED NULL,
    recorded_by BIGINT UNSIGNED NULL COMMENT 'NULL only for future automated sources',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    voided_at DATETIME NULL,
    voided_by BIGINT UNSIGNED NULL,
    void_reason VARCHAR(500) NULL,
    active_reference VARCHAR(100) GENERATED ALWAYS AS (IF(status = 'confirmed', reference, NULL)) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_active_reference (method, active_reference),
    UNIQUE KEY uq_payments_provider_transaction (source, provider_transaction_id),
    KEY idx_payments_order_status (order_id, status),
    KEY idx_payments_company_date (company_id, paid_on),
    -- ON UPDATE CASCADE so a merged enquiry's payments follow the order (D-050).
    CONSTRAINT fk_payments_order_company FOREIGN KEY (order_id, company_id) REFERENCES orders (id, company_id) ON UPDATE CASCADE,
    CONSTRAINT fk_payments_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_payments_proof FOREIGN KEY (proof_file_id) REFERENCES files (id),
    CONSTRAINT fk_payments_recorded_by FOREIGN KEY (recorded_by) REFERENCES users (id),
    CONSTRAINT fk_payments_voided_by FOREIGN KEY (voided_by) REFERENCES users (id),
    CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Payment history. Never deleted; mistakes are voided. Balance = orders.agreed_amount - confirmed payments';

-- ---------------------------------------------------------------------------------------------
-- Gallery consent (D-041)
-- ---------------------------------------------------------------------------------------------

CREATE TABLE gallery_consents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    project_id BIGINT UNSIGNED NOT NULL,
    company_id BIGINT UNSIGNED NOT NULL,
    wording_version VARCHAR(20) NOT NULL,
    wording_text TEXT NOT NULL COMMENT 'Exact wording the client agreed to',
    show_company_name BOOLEAN NOT NULL DEFAULT FALSE,
    method ENUM('client_portal','staff_recorded') NOT NULL,
    channel ENUM('whatsapp','phone','email','in_person','other') NULL,
    evidence_file_id BIGINT UNSIGNED NULL,
    note VARCHAR(500) NULL COMMENT 'For staff-recorded consent: when and how the client agreed',
    granted_by BIGINT UNSIGNED NOT NULL COMMENT 'Client who agreed, or staff member who recorded it',
    granted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45) NULL,
    withdrawn_at DATETIME NULL,
    withdrawn_by BIGINT UNSIGNED NULL,
    withdrawal_note VARCHAR(500) NULL,
    active_project_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(withdrawn_at IS NULL, project_id, NULL)) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_gallery_consent_one_active (active_project_id),
    KEY idx_gallery_consent_project (project_id, granted_at),
    CONSTRAINT fk_consent_project_company FOREIGN KEY (project_id, company_id) REFERENCES projects (id, company_id),
    CONSTRAINT fk_consent_evidence FOREIGN KEY (evidence_file_id) REFERENCES files (id),
    CONSTRAINT fk_consent_granted_by FOREIGN KEY (granted_by) REFERENCES users (id),
    CONSTRAINT fk_consent_withdrawn_by FOREIGN KEY (withdrawn_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Client permission to publish a project, with withdrawal history';

-- ---------------------------------------------------------------------------------------------
-- Historical download requests (D-005, D-040)
-- ---------------------------------------------------------------------------------------------

CREATE TABLE download_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    file_id BIGINT UNSIGNED NOT NULL,
    company_id BIGINT UNSIGNED NOT NULL,
    requested_by BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(1000) NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    review_note VARCHAR(1000) NULL,
    delivery_method ENUM('portal_download','sent_off_platform') NULL
        COMMENT 'portal_download: client may download a limited number of times until download_expires_at',
    download_expires_at DATETIME NULL,
    max_downloads TINYINT UNSIGNED NOT NULL DEFAULT 3,
    download_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_downloaded_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_download_requests_status (status, created_at),
    KEY idx_download_requests_company (company_id, created_at),
    KEY idx_download_requests_file (file_id),
    CONSTRAINT fk_download_file FOREIGN KEY (file_id) REFERENCES files (id),
    CONSTRAINT fk_download_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_download_requested_by FOREIGN KEY (requested_by) REFERENCES users (id),
    CONSTRAINT fk_download_reviewed_by FOREIGN KEY (reviewed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Client requests for historical files and their outcome';

-- ---------------------------------------------------------------------------------------------
-- Notifications (D-037) and reviews (D-042)
-- ---------------------------------------------------------------------------------------------

CREATE TABLE notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    recipient VARCHAR(255) NOT NULL COMMENT 'Email address or E.164 phone at the time of sending',
    channel ENUM('email','sms') NOT NULL,
    event VARCHAR(64) NOT NULL COMMENT 'e.g. order.received, quotation.sent',
    subject VARCHAR(255) NULL,
    body TEXT NOT NULL,
    order_id BIGINT UNSIGNED NULL,
    status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(500) NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_status (status, created_at),
    KEY idx_notifications_user (user_id, created_at),
    KEY idx_notifications_order (order_id),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_notifications_order FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Outgoing transactional messages';

CREATE TABLE reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    company_id BIGINT UNSIGNED NOT NULL,
    project_id BIGINT UNSIGNED NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NULL,
    show_as ENUM('company','anonymous') NOT NULL DEFAULT 'company',
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    moderated_by BIGINT UNSIGNED NULL,
    moderated_at DATETIME NULL,
    moderation_note VARCHAR(500) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reviews_order (order_id) COMMENT 'One review per completed order',
    KEY idx_reviews_status (status, created_at),
    CONSTRAINT fk_reviews_order_company FOREIGN KEY (order_id, company_id) REFERENCES orders (id, company_id),
    CONSTRAINT fk_reviews_project FOREIGN KEY (project_id) REFERENCES projects (id),
    CONSTRAINT fk_reviews_moderated_by FOREIGN KEY (moderated_by) REFERENCES users (id),
    CONSTRAINT fk_reviews_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Moderated customer reviews';

-- ---------------------------------------------------------------------------------------------
-- Schema version tracking
-- ---------------------------------------------------------------------------------------------

CREATE TABLE schema_migrations (
    version VARCHAR(100) NOT NULL,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Applied schema versions';

INSERT INTO schema_migrations (version) VALUES ('0001_v1_baseline');

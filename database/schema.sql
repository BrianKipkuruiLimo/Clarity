-- Clarity Media Place - V1 MySQL schema
-- UTC timestamps; review before execution.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE companies (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Unique company identifier',
    name VARCHAR(150) NOT NULL COMMENT 'Studio or client company name',
    is_studio BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'TRUE when this company is the creative studio',
    email VARCHAR(255) NULL COMMENT 'Primary company email',
    phone VARCHAR(32) NULL COMMENT 'Primary company phone',
    address VARCHAR(500) NULL COMMENT 'Postal address',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC update timestamp',
    PRIMARY KEY (id),
    KEY idx_companies_is_studio (is_studio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Studio and client company records';

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Unique user identifier',
    company_id BIGINT UNSIGNED NULL COMMENT 'Owning company',
    name VARCHAR(150) NOT NULL COMMENT 'Display name',
    email VARCHAR(255) NULL COMMENT 'Unique login email',
    phone VARCHAR(32) NULL COMMENT 'Unique login/recovery phone',
    password_hash VARCHAR(255) NULL COMMENT 'password_hash output',
    role ENUM('super_admin','designer','client') NOT NULL DEFAULT 'client' COMMENT 'Account role',
    status ENUM('pending','active','disabled','locked') NOT NULL DEFAULT 'pending' COMMENT 'Account status',
    last_login_at DATETIME NULL COMMENT 'UTC last login',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC update timestamp',
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_phone (phone),
    KEY idx_users_company_role (company_id, role),
    CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Platform accounts';

CREATE TABLE user_permissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Permission identifier',
    user_id BIGINT UNSIGNED NOT NULL COMMENT 'Designer account',
    permission ENUM('create','edit','approve','upload','manage_payments','manage_gallery') NOT NULL COMMENT 'Granted action',
    granted_by BIGINT UNSIGNED NULL COMMENT 'Super administrator',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC grant timestamp',
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_permission (user_id, permission),
    KEY idx_permissions_granted_by (granted_by),
    CONSTRAINT fk_permissions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_permissions_granted_by FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Designer action permissions';

CREATE TABLE otp_codes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'OTP identifier',
    user_id BIGINT UNSIGNED NOT NULL COMMENT 'Target account',
    code_hash CHAR(64) NOT NULL COMMENT 'SHA-256 hash of one-time code',
    expires_at DATETIME NOT NULL COMMENT 'UTC expiry',
    consumed_at DATETIME NULL COMMENT 'UTC use timestamp',
    attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Failed attempt count',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC issue timestamp',
    PRIMARY KEY (id),
    KEY idx_otp_user_expiry (user_id, expires_at),
    CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Temporary hashed verification codes';

CREATE TABLE folders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Folder identifier',
    parent_id BIGINT UNSIGNED NULL COMMENT 'Parent folder',
    name VARCHAR(150) NOT NULL COMMENT 'Folder name',
    slug VARCHAR(180) NOT NULL COMMENT 'Unique folder slug',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Display order',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC update timestamp',
    PRIMARY KEY (id),
    UNIQUE KEY uq_folders_slug (slug),
    KEY idx_folders_parent_sort (parent_id, sort_order),
    CONSTRAINT fk_folders_parent FOREIGN KEY (parent_id) REFERENCES folders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Hierarchical content folders';

CREATE TABLE content (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Content identifier',
    folder_id BIGINT UNSIGNED NULL COMMENT 'Containing folder',
    author_id BIGINT UNSIGNED NULL COMMENT 'Content author',
    content_type ENUM('blog','video','podcast') NOT NULL COMMENT 'Content subtype',
    title VARCHAR(255) NOT NULL COMMENT 'Content title',
    slug VARCHAR(255) NOT NULL COMMENT 'Unique content slug',
    excerpt VARCHAR(1000) NULL COMMENT 'Listing summary',
    body MEDIUMTEXT NULL COMMENT 'Blog body or description',
    media_url VARCHAR(2048) NULL COMMENT 'Media URL',
    thumbnail_url VARCHAR(2048) NULL COMMENT 'Thumbnail URL',
    duration_seconds INT UNSIGNED NULL COMMENT 'Duration for video/podcast',
    transcript MEDIUMTEXT NULL COMMENT 'Optional transcript',
    status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft' COMMENT 'Publication status',
    published_at DATETIME NULL COMMENT 'UTC publication timestamp',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC update timestamp',
    PRIMARY KEY (id),
    UNIQUE KEY uq_content_slug (slug),
    KEY idx_content_folder_status (folder_id, status),
    KEY idx_content_author_status (author_id, status),
    CONSTRAINT fk_content_folder FOREIGN KEY (folder_id) REFERENCES folders(id) ON DELETE SET NULL,
    CONSTRAINT fk_content_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Blog, video, and podcast content';

CREATE TABLE seo_metadata (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'SEO metadata identifier',
    content_id BIGINT UNSIGNED NOT NULL COMMENT 'Owning content',
    meta_title VARCHAR(255) NULL COMMENT 'Search title',
    meta_description VARCHAR(500) NULL COMMENT 'Search description',
    canonical_url VARCHAR(2048) NULL COMMENT 'Canonical URL',
    robots_directive VARCHAR(100) NULL COMMENT 'Robots directive',
    og_title VARCHAR(255) NULL COMMENT 'Open Graph title',
    og_description VARCHAR(500) NULL COMMENT 'Open Graph description',
    og_image_url VARCHAR(2048) NULL COMMENT 'Open Graph image',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC update timestamp',
    PRIMARY KEY (id),
    UNIQUE KEY uq_seo_content (content_id),
    CONSTRAINT fk_seo_content FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='SEO metadata';

CREATE TABLE catalog_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Category identifier',
    name VARCHAR(150) NOT NULL COMMENT 'Category name',
    slug VARCHAR(180) NOT NULL COMMENT 'Unique category slug',
    description VARCHAR(1000) NULL COMMENT 'Category description',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Display order',
    PRIMARY KEY (id),
    UNIQUE KEY uq_catalog_category_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Catalog categories';

CREATE TABLE catalog_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Catalog item identifier',
    category_id BIGINT UNSIGNED NULL COMMENT 'Owning category',
    name VARCHAR(180) NOT NULL COMMENT 'Item name',
    slug VARCHAR(200) NOT NULL COMMENT 'Unique item slug',
    description TEXT NULL COMMENT 'Item description',
    pricing_type ENUM('fixed','indicative','negotiated') NOT NULL DEFAULT 'negotiated' COMMENT 'Pricing model',
    active BOOLEAN NOT NULL DEFAULT TRUE COMMENT 'Available for purchase',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC update timestamp',
    PRIMARY KEY (id),
    UNIQUE KEY uq_catalog_item_slug (slug),
    KEY idx_catalog_category_active (category_id, active),
    CONSTRAINT fk_catalog_category FOREIGN KEY (category_id) REFERENCES catalog_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Creative products and services';

CREATE TABLE catalog_specifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Specification identifier',
    item_id BIGINT UNSIGNED NOT NULL COMMENT 'Catalog item',
    name VARCHAR(150) NOT NULL COMMENT 'Specification name',
    value_type ENUM('text','number','boolean','choice') NOT NULL DEFAULT 'text' COMMENT 'Input type',
    choices TEXT NULL COMMENT 'JSON or delimited choices',
    required BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'Required value',
    PRIMARY KEY (id),
    KEY idx_spec_item (item_id),
    CONSTRAINT fk_spec_item FOREIGN KEY (item_id) REFERENCES catalog_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Catalog item specifications';

CREATE TABLE catalog_prices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Price identifier',
    item_id BIGINT UNSIGNED NOT NULL COMMENT 'Catalog item',
    amount DECIMAL(12,2) NOT NULL COMMENT 'Indicative or fixed amount',
    currency CHAR(3) NOT NULL DEFAULT 'KES' COMMENT 'ISO currency',
    effective_from DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC effective timestamp',
    effective_to DATETIME NULL COMMENT 'UTC expiration timestamp',
    PRIMARY KEY (id),
    KEY idx_price_item_effective (item_id, effective_from),
    CONSTRAINT fk_price_item FOREIGN KEY (item_id) REFERENCES catalog_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Catalog price history';

CREATE TABLE projects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Project identifier',
    company_id BIGINT UNSIGNED NOT NULL COMMENT 'Client company',
    created_by BIGINT UNSIGNED NULL COMMENT 'Creator',
    title VARCHAR(255) NOT NULL COMMENT 'Project title',
    slug VARCHAR(255) NULL COMMENT 'Unique public slug',
    description TEXT NULL COMMENT 'Project description',
    gallery_published BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'Public gallery status',
    gallery_approved_by BIGINT UNSIGNED NULL COMMENT 'Administrator who approved publication',
    gallery_approved_at DATETIME NULL COMMENT 'UTC approval timestamp',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC update timestamp',
    PRIMARY KEY (id),
    UNIQUE KEY uq_projects_slug (slug),
    KEY idx_projects_company (company_id),
    KEY idx_projects_published (gallery_published),
    CONSTRAINT fk_projects_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT fk_projects_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_projects_approver FOREIGN KEY (gallery_approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Client project records';

CREATE TABLE project_assets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Project asset identifier',
    project_id BIGINT UNSIGNED NOT NULL COMMENT 'Owning project',
    original_name VARCHAR(255) NOT NULL COMMENT 'Original upload name',
    storage_name VARCHAR(255) NOT NULL COMMENT 'Safe server filename',
    storage_path VARCHAR(1024) NOT NULL COMMENT 'Private server path',
    mime_type VARCHAR(127) NOT NULL COMMENT 'Server-inspected MIME',
    file_size BIGINT UNSIGNED NOT NULL COMMENT 'Bytes',
    asset_type ENUM('brief','draft','approved_artwork','printing_file','brand_asset','gallery') NOT NULL COMMENT 'Asset category',
    version_no INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Immutable version number',
    uploaded_by BIGINT UNSIGNED NULL COMMENT 'Uploader',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC upload timestamp',
    PRIMARY KEY (id),
    UNIQUE KEY uq_project_asset_storage (storage_name),
    KEY idx_project_asset_type_version (project_id, asset_type, version_no),
    CONSTRAINT fk_project_asset_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_asset_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Private project file metadata';

CREATE TABLE orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Order identifier',
    company_id BIGINT UNSIGNED NOT NULL COMMENT 'Client company',
    client_user_id BIGINT UNSIGNED NULL COMMENT 'Submitting client',
    project_id BIGINT UNSIGNED NULL COMMENT 'Related project',
    reference_project_id BIGINT UNSIGNED NULL COMMENT 'Reference This Project source',
    order_type ENUM('direct','quotation') NOT NULL COMMENT 'Intake type',
    status ENUM('order_received','brief_under_review','quotation_sent','awaiting_approval_payment','design_in_progress','draft_submitted','revision_requested','client_approval','production_printing','completed_delivered') NOT NULL DEFAULT 'order_received' COMMENT 'Current lifecycle status',
    brief TEXT NULL COMMENT 'Customer brief',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC update timestamp',
    PRIMARY KEY (id),
    KEY idx_orders_company_status (company_id, status),
    KEY idx_orders_project (project_id),
    KEY idx_orders_reference_project (reference_project_id),
    CONSTRAINT fk_orders_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT fk_orders_client FOREIGN KEY (client_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_reference FOREIGN KEY (reference_project_id) REFERENCES projects(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Direct orders and quotation requests';

CREATE TABLE order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Order item identifier',
    order_id BIGINT UNSIGNED NOT NULL COMMENT 'Owning order',
    catalog_item_id BIGINT UNSIGNED NULL COMMENT 'Catalog source',
    item_name VARCHAR(180) NOT NULL COMMENT 'Item name snapshot',
    quantity INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Quantity',
    specifications JSON NULL COMMENT 'Captured specifications',
    unit_price DECIMAL(12,2) NULL COMMENT 'Agreed or indicative unit price',
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_order_items_catalog FOREIGN KEY (catalog_item_id) REFERENCES catalog_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Order line items';

CREATE TABLE quotations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Quotation identifier',
    order_id BIGINT UNSIGNED NOT NULL COMMENT 'Owning order',
    status ENUM('draft','sent','under_discussion','accepted','rejected') NOT NULL DEFAULT 'draft' COMMENT 'Quotation state',
    initial_amount DECIMAL(12,2) NOT NULL COMMENT 'Initial quoted amount',
    final_agreed_amount DECIMAL(12,2) NULL COMMENT 'Final negotiated amount',
    currency CHAR(3) NOT NULL DEFAULT 'KES' COMMENT 'ISO currency',
    valid_until DATETIME NULL COMMENT 'UTC expiry',
    sent_at DATETIME NULL COMMENT 'UTC sent timestamp',
    accepted_at DATETIME NULL COMMENT 'UTC acceptance timestamp',
    created_by BIGINT UNSIGNED NULL COMMENT 'Designer',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC update timestamp',
    PRIMARY KEY (id),
    KEY idx_quotations_order_status (order_id, status),
    CONSTRAINT fk_quotations_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_quotations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Quotation records';

CREATE TABLE quotation_revisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Revision identifier',
    quotation_id BIGINT UNSIGNED NOT NULL COMMENT 'Parent quotation',
    revision_no INT UNSIGNED NOT NULL COMMENT 'Revision number',
    amount DECIMAL(12,2) NOT NULL COMMENT 'Revised amount',
    notes TEXT NULL COMMENT 'Revision notes',
    created_by BIGINT UNSIGNED NULL COMMENT 'Responsible account',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    PRIMARY KEY (id),
    UNIQUE KEY uq_quotation_revision (quotation_id, revision_no),
    CONSTRAINT fk_revision_quotation FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE CASCADE,
    CONSTRAINT fk_revision_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Immutable quotation revisions';

CREATE TABLE order_status_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'History identifier',
    order_id BIGINT UNSIGNED NOT NULL COMMENT 'Owning order',
    status VARCHAR(64) NOT NULL COMMENT 'Status value',
    changed_by BIGINT UNSIGNED NULL COMMENT 'Responsible account',
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC change timestamp',
    note VARCHAR(1000) NULL COMMENT 'Optional status note',
    PRIMARY KEY (id),
    KEY idx_status_history_order_time (order_id, changed_at),
    CONSTRAINT fk_status_history_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_status_history_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Traceable order status history';

CREATE TABLE payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Payment identifier',
    order_id BIGINT UNSIGNED NOT NULL COMMENT 'Owning order',
    company_id BIGINT UNSIGNED NOT NULL COMMENT 'Paying client',
    amount DECIMAL(12,2) NOT NULL COMMENT 'Payment amount',
    payment_date DATETIME NOT NULL COMMENT 'UTC payment date',
    method VARCHAR(64) NOT NULL COMMENT 'Manual payment method',
    reference VARCHAR(150) NULL COMMENT 'Reference number',
    receipt_path VARCHAR(1024) NULL COMMENT 'Private receipt path',
    balance_after DECIMAL(12,2) NULL COMMENT 'Calculated outstanding balance',
    recorded_by BIGINT UNSIGNED NULL COMMENT 'Authorized recorder',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    PRIMARY KEY (id),
    KEY idx_payments_order_date (order_id, payment_date),
    KEY idx_payments_company (company_id),
    CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_payments_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT fk_payments_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Manual V1 payment history';

CREATE TABLE download_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Download request identifier',
    client_user_id BIGINT UNSIGNED NOT NULL COMMENT 'Requesting client',
    project_asset_id BIGINT UNSIGNED NOT NULL COMMENT 'Requested asset',
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' COMMENT 'Review status',
    reviewed_by BIGINT UNSIGNED NULL COMMENT 'Reviewer',
    reviewed_at DATETIME NULL COMMENT 'UTC review timestamp',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC request timestamp',
    PRIMARY KEY (id),
    KEY idx_download_requests_status (status),
    CONSTRAINT fk_download_client FOREIGN KEY (client_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_download_asset FOREIGN KEY (project_asset_id) REFERENCES project_assets(id) ON DELETE CASCADE,
    CONSTRAINT fk_download_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Historical file download requests';

CREATE TABLE notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Notification identifier',
    user_id BIGINT UNSIGNED NOT NULL COMMENT 'Recipient',
    channel ENUM('email','sms') NOT NULL COMMENT 'Delivery channel',
    template VARCHAR(100) NOT NULL COMMENT 'Template name',
    payload JSON NULL COMMENT 'Message data',
    status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending' COMMENT 'Delivery status',
    sent_at DATETIME NULL COMMENT 'UTC sent timestamp',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    PRIMARY KEY (id),
    KEY idx_notifications_user_status (user_id, status),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Email and SMS notification queue';

CREATE TABLE reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Review identifier',
    company_id BIGINT UNSIGNED NOT NULL COMMENT 'Reviewing client',
    project_id BIGINT UNSIGNED NULL COMMENT 'Reviewed project',
    rating TINYINT UNSIGNED NOT NULL COMMENT 'Rating from 1 to 5',
    comment TEXT NULL COMMENT 'Public or private comment',
    created_by BIGINT UNSIGNED NULL COMMENT 'Reviewer account',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC creation timestamp',
    PRIMARY KEY (id),
    KEY idx_reviews_project (project_id),
    CONSTRAINT fk_reviews_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
    CONSTRAINT fk_reviews_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Customer ratings and comments';

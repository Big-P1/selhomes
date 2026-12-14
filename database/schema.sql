-- SELHOMES — migration 001: initial schema (MySQL 8 / MariaDB 10.6+, InnoDB, utf8mb4).
-- All timestamps are UTC (the app sets time_zone = '+00:00' on every connection).
-- AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
-- AI-assisted sections, reasons and implications: Assisted with SQL table creation, constraints, relationships and indexes to improve database integrity.
-- Human contribution (as reported): Identified business entities, required information, property attributes and database requirements.

SET NAMES utf8mb4;

CREATE TABLE staff (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email           VARCHAR(254) NOT NULL,
    display_name    VARCHAR(120) NOT NULL,
    password_hash   VARCHAR(255) NULL,                -- NULL until the invitation is activated
    role            ENUM('admin','property_manager','support') NOT NULL,
    status          ENUM('invited','active','disabled') NOT NULL DEFAULT 'invited',
    session_version INT UNSIGNED NOT NULL DEFAULT 1,  -- bumped to end all sessions
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_staff_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE staff_tokens (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_id    INT UNSIGNED NOT NULL,
    purpose     ENUM('activate','reset') NOT NULL,
    token_hash  CHAR(64) NOT NULL,                    -- SHA-256 of the emailed token
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_token_hash (token_hash),
    KEY ix_tokens_expiry (expires_at),
    CONSTRAINT fk_tokens_staff FOREIGN KEY (staff_id) REFERENCES staff (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE property_categories (
    id    TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(40) NOT NULL,
    UNIQUE KEY uq_category_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE communities (
    id     SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name   VARCHAR(80) NOT NULL,
    region VARCHAR(80) NOT NULL,
    UNIQUE KEY uq_community (name, region)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE properties (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id        TINYINT UNSIGNED NOT NULL,
    community_id       SMALLINT UNSIGNED NOT NULL,
    title              VARCHAR(160) NOT NULL,
    property_type      VARCHAR(80) NOT NULL,
    location_detail    VARCHAR(200) NOT NULL,
    description        TEXT NOT NULL,
    price              DECIMAL(15,2) NOT NULL,
    currency           ENUM('GHS','USD') NOT NULL,
    bedrooms           TINYINT UNSIGNED NULL,
    bathrooms          DECIMAL(3,1) NULL,
    size_value         DECIMAL(12,2) NULL,
    size_unit          ENUM('sq_ft','sq_m','acres','plots') NULL,
    availability       ENUM('available','reserved','sold') NOT NULL DEFAULT 'available',
    publication_status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
    featured           TINYINT(1) NOT NULL DEFAULT 0,
    verified_at        DATETIME NULL,
    verified_by        INT UNSIGNED NULL,
    published_at       DATETIME NULL,
    created_by         INT UNSIGNED NOT NULL,
    updated_by         INT UNSIGNED NOT NULL,
    version            INT UNSIGNED NOT NULL DEFAULT 1,   -- optimistic locking
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT ck_price_positive CHECK (price > 0),
    CONSTRAINT ck_size_pair CHECK ((size_value IS NULL AND size_unit IS NULL) OR (size_value IS NOT NULL AND size_unit IS NOT NULL)),
    CONSTRAINT ck_verified_pair CHECK ((verified_at IS NULL) = (verified_by IS NULL)),
    KEY ix_props_public (publication_status, availability),
    KEY ix_props_category (category_id),
    KEY ix_props_community (community_id),
    KEY ix_props_price (currency, price),
    KEY ix_props_published (published_at),
    KEY ix_props_featured (featured, published_at),
    CONSTRAINT fk_props_category  FOREIGN KEY (category_id)  REFERENCES property_categories (id) ON DELETE RESTRICT,
    CONSTRAINT fk_props_community FOREIGN KEY (community_id) REFERENCES communities (id) ON DELETE RESTRICT,
    CONSTRAINT fk_props_verified  FOREIGN KEY (verified_by)  REFERENCES staff (id) ON DELETE RESTRICT,
    CONSTRAINT fk_props_created   FOREIGN KEY (created_by)   REFERENCES staff (id) ON DELETE RESTRICT,
    CONSTRAINT fk_props_updated   FOREIGN KEY (updated_by)   REFERENCES staff (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE property_features (
    property_id INT UNSIGNED NOT NULL,
    feature     VARCHAR(120) NOT NULL,
    PRIMARY KEY (property_id, feature),
    CONSTRAINT fk_features_property FOREIGN KEY (property_id) REFERENCES properties (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE property_images (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    storage_key CHAR(32) NOT NULL,
    mime        VARCHAR(20) NOT NULL,
    byte_size   INT UNSIGNED NOT NULL,
    width       SMALLINT UNSIGNED NOT NULL,
    height      SMALLINT UNSIGNED NOT NULL,
    alt_text    VARCHAR(200) NOT NULL DEFAULT '',
    sort_order  SMALLINT UNSIGNED NOT NULL,             -- 0 = cover photo
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_image_key (storage_key),
    UNIQUE KEY uq_image_order (property_id, sort_order),
    CONSTRAINT fk_images_property FOREIGN KEY (property_id) REFERENCES properties (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE seller_requests (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference             CHAR(13) NOT NULL,
    name                  VARCHAR(120) NOT NULL,
    phone                 VARCHAR(16) NOT NULL,
    email                 VARCHAR(254) NOT NULL,
    location              VARCHAR(200) NOT NULL,
    property_type         ENUM('House','Apartment','Townhouse','Commercial','Land','Other') NOT NULL,
    bedrooms              TINYINT UNSIGNED NULL,
    bathrooms             DECIMAL(3,1) NULL,
    size_value            DECIMAL(12,2) NULL,
    size_unit             ENUM('sq_ft','sq_m','acres','plots') NULL,
    expected_price        DECIMAL(15,2) NOT NULL,
    currency              ENUM('GHS','USD') NOT NULL,
    property_condition    ENUM('Brand New','Excellent Condition','Good Condition','Needs Renovation','Bare Land') NULL,
    timeline              ENUM('Immediately (Within 30 days)','1–3 Months','3–6 Months','Exploring Options / Market Valuation') NULL,
    additional_info       TEXT NULL,
    status                ENUM('new','reviewing','contacted','approved','rejected','closed') NOT NULL DEFAULT 'new',
    assigned_staff_id     INT UNSIGNED NULL,
    converted_property_id INT UNSIGNED NULL,
    privacy_ack_at        DATETIME NOT NULL,
    submission_key        CHAR(32) NOT NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT ck_seller_price CHECK (expected_price > 0),
    UNIQUE KEY uq_seller_reference (reference),
    UNIQUE KEY uq_seller_submission (submission_key),
    UNIQUE KEY uq_seller_converted (converted_property_id),
    KEY ix_seller_status (status, created_at),
    CONSTRAINT fk_seller_assignee  FOREIGN KEY (assigned_staff_id)     REFERENCES staff (id) ON DELETE RESTRICT,
    CONSTRAINT fk_seller_converted FOREIGN KEY (converted_property_id) REFERENCES properties (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE seller_images (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seller_request_id   INT UNSIGNED NOT NULL,
    private_storage_key CHAR(32) NOT NULL,
    mime                VARCHAR(20) NOT NULL,
    byte_size           INT UNSIGNED NOT NULL,
    width               SMALLINT UNSIGNED NOT NULL,
    height              SMALLINT UNSIGNED NOT NULL,
    sort_order          SMALLINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_seller_image_key (private_storage_key),
    UNIQUE KEY uq_seller_image_order (seller_request_id, sort_order),
    CONSTRAINT fk_seller_images_request FOREIGN KEY (seller_request_id) REFERENCES seller_requests (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE buyer_inquiries (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference         CHAR(13) NOT NULL,
    property_id       INT UNSIGNED NOT NULL,
    name              VARCHAR(120) NOT NULL,
    phone             VARCHAR(16) NOT NULL,
    email             VARCHAR(254) NOT NULL,
    message           TEXT NULL,
    status            ENUM('new','contacted','closed') NOT NULL DEFAULT 'new',
    assigned_staff_id INT UNSIGNED NULL,
    privacy_ack_at    DATETIME NOT NULL,
    submission_key    CHAR(32) NOT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_buyer_reference (reference),
    UNIQUE KEY uq_buyer_submission (submission_key),
    KEY ix_buyer_status (status, created_at),
    CONSTRAINT fk_buyer_property FOREIGN KEY (property_id)       REFERENCES properties (id) ON DELETE RESTRICT,
    CONSTRAINT fk_buyer_assignee FOREIGN KEY (assigned_staff_id) REFERENCES staff (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inquiry_notes (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seller_request_id INT UNSIGNED NULL,
    buyer_inquiry_id  INT UNSIGNED NULL,
    staff_id          INT UNSIGNED NOT NULL,
    note              TEXT NOT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- exactly one of the two inquiry links is set
    CONSTRAINT ck_note_one_parent CHECK ((seller_request_id IS NULL) <> (buyer_inquiry_id IS NULL)),
    KEY ix_notes_seller (seller_request_id),
    KEY ix_notes_buyer (buyer_inquiry_id),
    CONSTRAINT fk_notes_seller FOREIGN KEY (seller_request_id) REFERENCES seller_requests (id) ON DELETE RESTRICT,
    CONSTRAINT fk_notes_buyer  FOREIGN KEY (buyer_inquiry_id)  REFERENCES buyer_inquiries (id) ON DELETE RESTRICT,
    CONSTRAINT fk_notes_staff  FOREIGN KEY (staff_id)          REFERENCES staff (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_settings (
    setting_key   VARCHAR(50) PRIMARY KEY,
    setting_value VARCHAR(500) NOT NULL,
    updated_by    INT UNSIGNED NOT NULL,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_settings_staff FOREIGN KEY (updated_by) REFERENCES staff (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_log (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_id    INT UNSIGNED NULL,
    action      VARCHAR(60) NOT NULL,
    entity_type VARCHAR(40) NULL,
    entity_id   BIGINT UNSIGNED NULL,
    outcome     ENUM('success','failure','denied') NOT NULL,
    request_id  CHAR(16) NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_activity_time (created_at),
    KEY ix_activity_staff (staff_id),
    CONSTRAINT fk_activity_staff FOREIGN KEY (staff_id) REFERENCES staff (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_limits (
    key_hash     CHAR(64) NOT NULL,                     -- HMAC of bucket|identifier, never the raw IP/email
    window_start DATETIME NOT NULL,
    count        INT UNSIGNED NOT NULL,
    expires_at   DATETIME NOT NULL,
    PRIMARY KEY (key_hash, window_start),
    KEY ix_rate_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

CREATE TABLE notification_jobs (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seller_request_id INT UNSIGNED NULL,
    buyer_inquiry_id  INT UNSIGNED NULL,
    event_type        ENUM('seller_request_received','buyer_inquiry_received','listing_fee_paid') NOT NULL,
    status            ENUM('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',
    attempts          TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at   DATETIME NOT NULL,
    lease_until       DATETIME NULL,
    sent_at           DATETIME NULL,
    last_error_code   VARCHAR(40) NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ck_job_one_parent CHECK ((seller_request_id IS NULL) <> (buyer_inquiry_id IS NULL)),
    UNIQUE KEY uq_job_seller_event (seller_request_id, event_type),
    UNIQUE KEY uq_job_buyer_event (buyer_inquiry_id, event_type),
    KEY ix_jobs_due (status, next_attempt_at),
    CONSTRAINT fk_jobs_seller FOREIGN KEY (seller_request_id) REFERENCES seller_requests (id) ON DELETE RESTRICT,
    CONSTRAINT fk_jobs_buyer  FOREIGN KEY (buyer_inquiry_id)  REFERENCES buyer_inquiries (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Listing service fee paid through Paystack. Property purchases are NOT paid here.
CREATE TABLE payments (
    id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference              CHAR(14) NOT NULL,           -- PAY-XXXXXXXXXX, also sent to Paystack
    seller_request_id      INT UNSIGNED NOT NULL,
    purpose                ENUM('listing_fee') NOT NULL,
    amount                 DECIMAL(15,2) NOT NULL,      -- fee at the time of payment (fees can change later)
    currency               ENUM('GHS','USD') NOT NULL,
    status                 ENUM('pending','success','failed','abandoned') NOT NULL DEFAULT 'pending',
    channel                VARCHAR(20) NULL,            -- card / mobile_money, from Paystack verification
    gateway_transaction_id VARCHAR(40) NULL,
    paid_at                DATETIME NULL,
    created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT ck_payment_amount CHECK (amount > 0),
    UNIQUE KEY uq_payment_reference (reference),
    KEY ix_payment_request (seller_request_id, status),
    CONSTRAINT fk_payment_request FOREIGN KEY (seller_request_id) REFERENCES seller_requests (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reference data required by the public site (categories are fixed by the brief).
INSERT INTO property_categories (name) VALUES ('Residential'), ('Commercial'), ('Land');

-- Communities already named on the existing website. CONFIRM with the owner; edit via a migration.
INSERT INTO communities (name, region) VALUES
    ('Cantonments', 'Greater Accra'),
    ('Airport Residential', 'Greater Accra'),
    ('East Legon', 'Greater Accra'),
    ('Labone', 'Greater Accra'),
    ('Ridge', 'Greater Accra'),
    ('Spintex', 'Greater Accra'),
    ('Aburi Hills', 'Eastern');

-- SELHOMES — migration 002: communities used by the first real listings (owner-supplied).
-- AI assistance: drafted with Claude (Anthropic); see docs/AI-DECLARATION.md.
INSERT IGNORE INTO communities (name, region) VALUES
    ('Adenta', 'Greater Accra'),
    ('Borteyman', 'Greater Accra'),
    ('Oyarifa', 'Greater Accra'),
    ('Accra', 'Greater Accra');

-- Record applied migrations so tools/migrate.php does not re-run them.
CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(100) PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT IGNORE INTO schema_migrations (version) VALUES ('001_initial_schema'), ('002_more_communities'), ('003_rename_categories');

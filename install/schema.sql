-- ============================================================
--  KPI Manager — Database schema
--  Developed by Ing. DJOUAKEP DIEKEP Junior
--  © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS settings (
    skey   VARCHAR(64) PRIMARY KEY,
    svalue TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS entities (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    code        VARCHAR(20)  NULL,
    parent_id   INT NULL,
    head_user_id INT NULL,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS positions (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    title      VARCHAR(150) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    employee_code        VARCHAR(30)  NULL UNIQUE,
    first_name           VARCHAR(80)  NOT NULL,
    last_name            VARCHAR(80)  NOT NULL,
    email                VARCHAR(150) NOT NULL UNIQUE,
    password_hash        VARCHAR(255) NOT NULL,
    role                 ENUM('superadmin','admin','director','manager','employee') NOT NULL DEFAULT 'employee',
    entity_id            INT NULL,
    position_id          INT NULL,
    manager_id           INT NULL,
    hire_date            DATE NULL,
    phone                VARCHAR(30) NULL,
    signature            MEDIUMTEXT NULL,
    lang                 CHAR(2) NOT NULL DEFAULT 'fr',
    is_active            TINYINT(1) NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 1,
    failed_logins        INT NOT NULL DEFAULT 0,
    locked_until         DATETIME NULL,
    last_login           DATETIME NULL,
    created_at           DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY (entity_id), KEY (manager_id), KEY (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kpi_templates (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    description TEXT NULL,
    period_type ENUM('monthly','quarterly','semiannual','annual') NOT NULL DEFAULT 'monthly',
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_by  INT NULL,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kpi_items (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    template_id       INT NOT NULL,
    name              VARCHAR(200) NOT NULL,
    description       TEXT NULL,
    unit              VARCHAR(30) NULL,
    measure_type      ENUM('direct','formula','qualitative') NOT NULL DEFAULT 'direct',
    formula           VARCHAR(255) NULL,
    variables         TEXT NULL,
    target            DECIMAL(14,2) NOT NULL DEFAULT 100,
    weight            DECIMAL(6,2)  NOT NULL DEFAULT 10,
    direction         ENUM('higher','lower') NOT NULL DEFAULT 'higher',
    requires_evidence TINYINT(1) NOT NULL DEFAULT 0,
    sort_order        INT NOT NULL DEFAULT 0,
    KEY (template_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campaigns (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    period_type ENUM('monthly','quarterly','semiannual','annual') NOT NULL DEFAULT 'monthly',
    start_date  DATE NOT NULL,
    end_date    DATE NOT NULL,
    deadline    DATE NOT NULL,
    status      ENUM('draft','open','closed') NOT NULL DEFAULT 'open',
    created_by  INT NULL,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evaluations (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    reference           VARCHAR(30) NULL UNIQUE,
    campaign_id         INT NOT NULL,
    user_id             INT NOT NULL,
    template_id         INT NOT NULL,
    manager_id          INT NULL,
    status              ENUM('draft','submitted','returned','manager_approved','validated') NOT NULL DEFAULT 'draft',
    total_score         DECIMAL(6,2) NULL,
    rating              VARCHAR(40) NULL,
    self_comment        TEXT NULL,
    manager_comment     TEXT NULL,
    final_comment       TEXT NULL,
    employee_signature  MEDIUMTEXT NULL,
    employee_signed_at  DATETIME NULL,
    manager_signature   MEDIUMTEXT NULL,
    manager_signed_at   DATETIME NULL,
    validator_id        INT NULL,
    validator_signature MEDIUMTEXT NULL,
    validated_at        DATETIME NULL,
    submitted_at        DATETIME NULL,
    created_at          DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_campaign_user (campaign_id, user_id),
    KEY (user_id), KEY (manager_id), KEY (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evaluation_items (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    evaluation_id    INT NOT NULL,
    kpi_item_id      INT NULL,
    name             VARCHAR(200) NOT NULL,
    description      TEXT NULL,
    unit             VARCHAR(30) NULL,
    measure_type     ENUM('direct','formula','qualitative') NOT NULL DEFAULT 'direct',
    formula          VARCHAR(255) NULL,
    variables        TEXT NULL,
    target           DECIMAL(14,2) NOT NULL DEFAULT 100,
    weight           DECIMAL(6,2)  NOT NULL DEFAULT 10,
    direction        ENUM('higher','lower') NOT NULL DEFAULT 'higher',
    requires_evidence TINYINT(1) NOT NULL DEFAULT 0,
    sort_order       INT NOT NULL DEFAULT 0,
    inputs           TEXT NULL,
    actual           DECIMAL(14,2) NULL,
    achievement      DECIMAL(8,2) NULL,
    score            DECIMAL(8,2) NULL,
    comment          TEXT NULL,
    manager_note     TEXT NULL,
    KEY (evaluation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evidences (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    evaluation_id      INT NOT NULL,
    evaluation_item_id INT NOT NULL,
    stored_name        VARCHAR(120) NOT NULL,
    original_name      VARCHAR(255) NOT NULL,
    mime               VARCHAR(120) NULL,
    size               INT NOT NULL DEFAULT 0,
    uploaded_by        INT NULL,
    created_at         DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY (evaluation_id), KEY (evaluation_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evaluation_history (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    evaluation_id INT NOT NULL,
    user_id       INT NULL,
    action        VARCHAR(40) NOT NULL,
    comment       TEXT NULL,
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY (evaluation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    message    VARCHAR(255) NOT NULL,
    link       VARCHAR(255) NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NULL,
    action     VARCHAR(60) NOT NULL,
    details    TEXT NULL,
    ip         VARCHAR(45) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY (user_id), KEY (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

INSERT IGNORE INTO settings (skey, svalue) VALUES
('company_name', 'Mon Entreprise'),
('company_short', 'ME'),
('company_address', ''),
('company_phone', ''),
('company_email', ''),
('primary_color', '#1d4ed8'),
('logo', ''),
('default_lang', 'fr'),
('validation_levels', '2'),
('achievement_cap', '120'),
('evidence_max_mb', '10'),
('rating_bands', '[{"min":90,"fr":"Excellent","en":"Excellent","color":"#15803d"},{"min":75,"fr":"Très bien","en":"Very good","color":"#16a34a"},{"min":60,"fr":"Satisfaisant","en":"Satisfactory","color":"#ca8a04"},{"min":40,"fr":"À améliorer","en":"Needs improvement","color":"#ea580c"},{"min":0,"fr":"Insuffisant","en":"Unsatisfactory","color":"#dc2626"}]');

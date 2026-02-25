-- ─────────────────────────────────────────────────────────────────────────────
-- WP-FOSS Document Management – MySQL Schema
-- Run this in phpMyAdmin (SQL tab) against u450487460_SXvvwRDF1_docsdb
-- ─────────────────────────────────────────────────────────────────────────────

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ── organizations ─────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS organizations (
    id          BIGINT       NOT NULL AUTO_INCREMENT,
    name        VARCHAR(255) NOT NULL,
    logo_url    VARCHAR(500)          DEFAULT NULL,
    description       TEXT                  DEFAULT NULL,
    details           TEXT                  DEFAULT NULL,
    is_verified       TINYINT(1)   NOT NULL DEFAULT 0,
    drive_folder_id   VARCHAR(255)          DEFAULT NULL,
    drive_folder_url  VARCHAR(512)          DEFAULT NULL,
    apps_script_url   VARCHAR(512)          DEFAULT NULL,
    apps_script_secret VARCHAR(255)         DEFAULT NULL,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_organizations_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── users ─────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id                      BIGINT       NOT NULL AUTO_INCREMENT,
    username                VARCHAR(20)  NOT NULL,
    email                   VARCHAR(255) NOT NULL,
    password                VARCHAR(255) NOT NULL,
    verified                TINYINT(1)   NOT NULL DEFAULT 0,
    organization_id         BIGINT                DEFAULT NULL,
    google_id               VARCHAR(255)          DEFAULT NULL,
    google_refresh_token    TEXT                  DEFAULT NULL,
    drive_connected_email   VARCHAR(255)          DEFAULT NULL,
    dashboard_category_ids  TEXT                  DEFAULT NULL,
    dashboard_link_ids      TEXT                  DEFAULT NULL,
    created_at              TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email    (email),
    UNIQUE KEY uq_users_google   (google_id),
    CONSTRAINT fk_users_organization
        FOREIGN KEY (organization_id) REFERENCES organizations (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── user_roles ────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS user_roles (
    user_id BIGINT      NOT NULL,
    role    VARCHAR(50) NOT NULL,
    PRIMARY KEY (user_id, role),
    CONSTRAINT fk_user_roles_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── categories ────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS categories (
    id              BIGINT       NOT NULL AUTO_INCREMENT,
    title           VARCHAR(255) NOT NULL,
    organization_id BIGINT                DEFAULT NULL,
    description     TEXT                  DEFAULT NULL,
    drive_folder_id VARCHAR(255)          DEFAULT NULL,
    min_role        VARCHAR(50)  NOT NULL DEFAULT 'ROLE_USER',
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_categories_organization
        FOREIGN KEY (organization_id) REFERENCES organizations (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── links ─────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS links (
    id          BIGINT        NOT NULL AUTO_INCREMENT,
    title       VARCHAR(255)  NOT NULL,
    url         VARCHAR(2048) NOT NULL,
    category_id BIGINT        NOT NULL,
    description   TEXT         NULL DEFAULT NULL,
    drive_item_id VARCHAR(255) NULL DEFAULT NULL,
    is_archived   TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_links_category
        FOREIGN KEY (category_id) REFERENCES categories (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── jwt_blacklist ─────────────────────────────────────────────────────────────
-- token_hash = SHA-256 of the JWT string (avoids indexing TEXT columns)
CREATE TABLE IF NOT EXISTS jwt_blacklist (
    id          BIGINT       NOT NULL AUTO_INCREMENT,
    token       TEXT         NOT NULL,
    token_hash  CHAR(64)     NOT NULL,
    expiry_date DATETIME     NOT NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_jwt_blacklist_hash (token_hash),
    KEY idx_jwt_blacklist_expiry (expiry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ── password_reset_tokens ──────────────────────────────────────────────────────
-- Stores secure single-use tokens for password reset emails.
-- Token expires 10 minutes after created_at and is deleted immediately after use.
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id         BIGINT       NOT NULL AUTO_INCREMENT,
    email      VARCHAR(255) NOT NULL,
    token      VARCHAR(64)  NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reset_token (token),
    KEY idx_reset_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────────────────────────
-- Seed: first admin user
-- Password is hashed with BCrypt – change via the signup page, then promote:
--
--   1. Go to https://fundibora.ke  →  sign up with your admin credentials
--   2. Then run the two queries below (replace 'your_admin_username'):
--
-- UPDATE users SET verified = 1 WHERE username = 'your_admin_username';
-- INSERT INTO user_roles (user_id, role)
--   SELECT id, 'ROLE_ADMIN' FROM users WHERE username = 'your_admin_username';
-- ─────────────────────────────────────────────────────────────────────────────

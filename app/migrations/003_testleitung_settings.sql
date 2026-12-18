-- SPDX-License-Identifier: MIT
-- Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)
-- Role "verantwortlich" becomes "testleitung", TOTP is removed, settings for legal links.

ALTER TABLE admin_users MODIFY role ENUM('aufsicht','verantwortlich','testleitung') NOT NULL;
UPDATE admin_users SET role = 'testleitung' WHERE role = 'verantwortlich';
ALTER TABLE admin_users MODIFY role ENUM('aufsicht','testleitung') NOT NULL;
UPDATE admin_users SET username = 'Testleitung' WHERE username = 'verantwortlich';
ALTER TABLE admin_users DROP COLUMN totp_secret;
ALTER TABLE admin_users DROP COLUMN last_totp_step;

CREATE TABLE IF NOT EXISTS settings (
    `key` VARCHAR(64) NOT NULL PRIMARY KEY,
    value TEXT NULL,
    updated_at DATETIME(3) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, value, updated_at) VALUES
    ('legal_terms_url', '', UTC_TIMESTAMP(3)),
    ('legal_privacy_url', '', UTC_TIMESTAMP(3)),
    ('legal_imprint_url', '', UTC_TIMESTAMP(3));

-- SPDX-License-Identifier: MIT
-- Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)
-- All timestamps are stored in UTC.

CREATE TABLE IF NOT EXISTS runs (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    date DATE NOT NULL,
    starts_at DATETIME(3) NOT NULL,
    variant CHAR(1) NOT NULL,
    status ENUM('geplant','freigeschaltet','laeuft','beendet') NOT NULL DEFAULT 'geplant',
    started_at DATETIME(3) NULL,
    ended_at DATETIME(3) NULL,
    time_scale DECIMAL(6,4) NOT NULL DEFAULT 1.0000,
    is_rehearsal TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidates (
    code CHAR(3) NOT NULL PRIMARY KEY,
    run_id TINYINT UNSIGNED NULL,
    time_ext_pct SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('ausgegeben','angemeldet','in_bearbeitung','abgeschlossen') NOT NULL DEFAULT 'ausgegeben',
    locked TINYINT(1) NOT NULL DEFAULT 0,
    current_part VARCHAR(16) NULL,
    last_seen DATETIME(3) NULL,
    queue_length SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_sync DATETIME(3) NULL,
    submit_hash CHAR(64) NULL,
    server_hash CHAR(64) NULL,
    submitted_at DATETIME(3) NULL,
    manual_hash CHAR(64) NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    KEY idx_candidates_run (run_id),
    CONSTRAINT fk_candidates_run FOREIGN KEY (run_id) REFERENCES runs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tokens (
    hash CHAR(64) NOT NULL PRIMARY KEY,
    candidate_code CHAR(3) NOT NULL,
    run_id TINYINT UNSIGNED NOT NULL,
    expires_at DATETIME(3) NOT NULL,
    created_at DATETIME(3) NOT NULL,
    KEY idx_tokens_candidate (candidate_code),
    CONSTRAINT fk_tokens_candidate FOREIGN KEY (candidate_code) REFERENCES candidates (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parts (
    candidate_code CHAR(3) NOT NULL,
    part CHAR(1) NOT NULL,
    started_at DATETIME(3) NOT NULL,
    ends_at DATETIME(3) NOT NULL,
    late_at DATETIME(3) NULL,
    submitted_at DATETIME(3) NULL,
    PRIMARY KEY (candidate_code, part),
    CONSTRAINT fk_parts_candidate FOREIGN KEY (candidate_code) REFERENCES candidates (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS answers (
    candidate_code CHAR(3) NOT NULL,
    item VARCHAR(16) NOT NULL,
    field VARCHAR(32) NOT NULL,
    value LONGTEXT NULL,
    client_ts DATETIME(3) NOT NULL,
    server_ts DATETIME(3) NOT NULL,
    late TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_answers (candidate_code, item, field),
    CONSTRAINT fk_answers_candidate FOREIGN KEY (candidate_code) REFERENCES candidates (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS snapshots (
    candidate_code CHAR(3) NOT NULL,
    item VARCHAR(16) NOT NULL,
    field VARCHAR(32) NOT NULL,
    value LONGTEXT NULL,
    client_ts DATETIME(3) NOT NULL,
    server_ts DATETIME(3) NOT NULL,
    UNIQUE KEY uq_snapshots (candidate_code, item, field),
    CONSTRAINT fk_snapshots_candidate FOREIGN KEY (candidate_code) REFERENCES candidates (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS manual_answers (
    candidate_code CHAR(3) NOT NULL,
    item VARCHAR(16) NOT NULL,
    field VARCHAR(32) NOT NULL,
    value LONGTEXT NULL,
    entered_by INT UNSIGNED NULL,
    entered_at DATETIME(3) NOT NULL,
    UNIQUE KEY uq_manual (candidate_code, item, field),
    CONSTRAINT fk_manual_candidate FOREIGN KEY (candidate_code) REFERENCES candidates (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS results (
    candidate_code CHAR(3) NOT NULL,
    part CHAR(1) NOT NULL,
    points SMALLINT NOT NULL,
    source ENUM('auto','manual') NOT NULL,
    computed_at DATETIME(3) NOT NULL,
    PRIMARY KEY (candidate_code, part, source),
    CONSTRAINT fk_results_candidate FOREIGN KEY (candidate_code) REFERENCES candidates (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pdfs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    candidate_code CHAR(3) NOT NULL,
    path VARCHAR(255) NOT NULL,
    sha256 CHAR(64) NOT NULL,
    size INT UNSIGNED NOT NULL,
    uploaded_at DATETIME(3) NOT NULL,
    KEY idx_pdfs_candidate (candidate_code),
    CONSTRAINT fk_pdfs_candidate FOREIGN KEY (candidate_code) REFERENCES candidates (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    totp_secret VARCHAR(128) NOT NULL,
    role ENUM('aufsicht','verantwortlich') NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    last_login DATETIME(3) NULL,
    last_totp_step BIGINT NULL,
    UNIQUE KEY uq_admin_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    username VARCHAR(64) NULL,
    action VARCHAR(64) NOT NULL,
    payload LONGTEXT NULL,
    created_at DATETIME(3) NOT NULL,
    KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    `key` CHAR(64) NOT NULL PRIMARY KEY,
    window_start INT UNSIGNED NOT NULL,
    count INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Copy to app/config.php (never commit it) and fill in the values.

return [
    'DB_DSN' => 'mysql:host=localhost;port=3306;dbname=vfa;charset=utf8mb4',
    'DB_USER' => 'vfa',
    'DB_PASS' => 'change-me',
    // Real content and keys (outside the document root). For development: data/sample
    'DATA_DIR' => __DIR__ . '/../data/sample',
    // PDFs, backups, logs, sessions (outside the document root)
    'STORAGE_DIR' => __DIR__ . '/../storage',
    // At least 32 random characters: php -r "echo bin2hex(random_bytes(32));"
    'SEED_SECRET' => 'change-me-to-a-long-random-string-of-64-hex-chars',
    // Optional: comma separated public IPs of the exam room
    'ALLOWED_EXAM_IPS' => '',
    'TIMEZONE' => 'Europe/Berlin',
];

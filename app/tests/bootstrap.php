<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

require dirname(__DIR__, 2) . '/vendor/autoload.php';

date_default_timezone_set('UTC');

\App\Infra\Config::set([
    'DATA_DIR' => dirname(__DIR__, 2) . '/data/sample',
    'STORAGE_DIR' => sys_get_temp_dir() . '/vfa-test-storage',
    'SEED_SECRET' => 'test-secret-0123456789abcdef0123456789abcdef',
    'TIMEZONE' => 'Europe/Berlin',
]);

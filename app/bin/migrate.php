<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Runs numbered SQL migrations from app/migrations that have not been applied yet.

require __DIR__ . '/bootstrap.php';

use App\Infra\Migrator;

$applied = Migrator::run();
foreach ($applied as $v) {
    echo "applied {$v}\n";
}
echo $applied === [] ? "Datenbank ist aktuell.\n" : \count($applied) . " Migration(en) ausgeführt.\n";

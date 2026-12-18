<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Hourly cron: php app/bin/purge.php --expired-tokens

require __DIR__ . '/bootstrap.php';

use App\Infra\Clock;
use App\Infra\Db;

$opt = cli_options($argv);
if (isset($opt['expired-tokens'])) {
    $n = Db::exec('DELETE FROM tokens WHERE expires_at < ?', [Clock::toDb(Clock::now())]);
    $m = Db::exec('DELETE FROM rate_limits WHERE window_start < ?', [time() - 86400]);
    echo "{$n} abgelaufene Tokens, {$m} Rate-Limit-Einträge gelöscht.\n";
} else {
    echo "Usage: php app/bin/purge.php --expired-tokens\n";
}

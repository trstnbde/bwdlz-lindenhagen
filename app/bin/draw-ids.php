<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Draws participant IDs with random_int() and assigns them to one or all regular runs.
// Usage: php app/bin/draw-ids.php --per-run=5 [--run=<id>]

require __DIR__ . '/bootstrap.php';

use App\Admin\Audit;
use App\Admin\Service;

$opt = cli_options($argv);
$perRun = (int) ($opt['per-run'] ?? 5);
if ($perRun < 1 || $perRun > 10) {
    fwrite(STDERR, "--per-run=1..10\n");
    exit(1);
}
$runs = Service::regularRunIds();
if (isset($opt['run'])) {
    $one = (int) $opt['run'];
    if (!in_array($one, $runs, true)) {
        fwrite(STDERR, "--run: kein regulärer Lauf mit dieser Nummer
");
        exit(1);
    }
    $runs = [$one];
}
$drawn = Service::drawIds($runs, $perRun);
foreach ($drawn as $run => $codes) {
    echo "Lauf {$run}: " . ($codes === [] ? '(bereits vollständig)' : implode(' ', $codes)) . "\n";
}
Audit::log('ids.draw', ['run' => isset($opt['run']) ? (string) $runs[0] : 'all', 'perRun' => $perRun, 'count' => array_sum(array_map('count', $drawn))], 'cli');

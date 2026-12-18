<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Key leak test: scans public/ (and optionally a list of extra files, e.g. downloaded API
// responses) for the unique markers of data/sample/key.*.json. Any hit fails with exit 1.
// Usage: php app/bin/check-leak.php [--dir=public] [--data=data/sample] [extra files...]

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__, 2);
$opts = ['dir' => $root . '/public', 'data' => $root . '/data/sample'];
$extra = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--(dir|data)=(.+)$/', $a, $m) === 1) {
        $opts[$m[1]] = $m[2];
    } else {
        $extra[] = $a;
    }
}

$markers = [];
foreach (glob($opts['data'] . '/key.*.json') ?: [] as $keyFile) {
    $key = json_decode((string) file_get_contents($keyFile), true);
    if (!is_array($key)) {
        fwrite(STDERR, "Ungültiger Schlüssel: {$keyFile}\n");
        exit(2);
    }
    if (is_string($key['marker'] ?? null)) {
        $markers[] = $key['marker'];
    }
    // Structural markers that only the key contains
    foreach (['"correct"', '"oneError"', '"scores"', '"target"'] as $m) {
        $markers[] = $m;
    }
}
$markers = array_values(array_unique($markers));
if ($markers === []) {
    fwrite(STDERR, "Keine Markierungen gefunden.\n");
    exit(2);
}

$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($opts['dir'], FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f instanceof SplFileInfo && $f->isFile()) {
        $files[] = $f->getPathname();
    }
}
$files = array_merge($files, $extra);
$hits = 0;
foreach ($files as $file) {
    $content = (string) file_get_contents($file);
    foreach ($markers as $m) {
        if (str_contains($content, $m)) {
            // vendored libraries may legitimately contain generic words; only the unique marker counts there
            if (str_contains($file, DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR) || str_contains($file, '/lib/')) {
                if (!str_starts_with($m, 'KEY')) {
                    continue;
                }
            }
            echo "LEAK: {$m} in {$file}\n";
            $hits++;
        }
    }
}
echo $hits === 0 ? 'Kein Schlüssel-Leck gefunden (' . count($files) . " Dateien geprüft).\n" : "{$hits} Treffer!\n";
exit($hits === 0 ? 0 : 1);

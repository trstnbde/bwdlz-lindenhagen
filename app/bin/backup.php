<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Daily backup (cron 02:30): mysqldump into storage/backups, keeps 7 days.
// Falls back to a PHP-generated SQL dump if mysqldump is not available.

require __DIR__ . '/bootstrap.php';

use App\Admin\Service;
use App\Infra\Config;
use App\Infra\Logger;

$dir = Config::storageDir() . '/backups';
if (!is_dir($dir) && !mkdir($dir, 0o700, true) && !is_dir($dir)) {
    fwrite(STDERR, "Kann {$dir} nicht anlegen\n");
    exit(1);
}
$file = $dir . '/vfa_' . gmdate('Ymd_His') . '.sql.gz';
$ok = false;
$dsn = Config::string('DB_DSN');
if (preg_match('/host=([^;]+)/', $dsn, $h) === 1 && preg_match('/dbname=([^;]+)/', $dsn, $d) === 1 && trim((string) shell_exec('command -v mysqldump')) !== '') {
    $cnf = tempnam(sys_get_temp_dir(), 'vfa');
    file_put_contents($cnf, "[client]\nuser=\"" . addcslashes(Config::string('DB_USER'), '"\\') . "\"\npassword=\"" . addcslashes(Config::string('DB_PASS'), '"\\') . "\"\nhost=\"" . $h[1] . "\"\n");
    chmod($cnf, 0o600);
    $cmd = 'mysqldump --defaults-extra-file=' . escapeshellarg($cnf) . ' --single-transaction --no-tablespaces ' . escapeshellarg($d[1])
        . ' | gzip > ' . escapeshellarg($file) . '; echo ${PIPESTATUS[0]}';
    $status = trim((string) shell_exec('bash -c ' . escapeshellarg($cmd)));
    unlink($cnf);
    $ok = $status === '0' && is_file($file) && filesize($file) > 100;
}
if (!$ok) {
    file_put_contents($file, (string) gzencode(Service::backupSql(), 9));
    $ok = is_file($file);
}
@chmod($file, 0o600);
// Retention: 7 days
foreach (glob($dir . '/vfa_*.sql.gz') ?: [] as $old) {
    if (filemtime($old) < time() - 7 * 86400) {
        unlink($old);
    }
}
Logger::info('backup written', ['file' => basename($file), 'ok' => $ok]);
echo ($ok ? 'Sicherung geschrieben: ' : 'Sicherung fehlgeschlagen: ') . $file . "\n";
exit($ok ? 0 : 1);

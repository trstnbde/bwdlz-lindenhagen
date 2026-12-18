<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Checks PHP version, extensions, configuration and directories.

require __DIR__ . '/bootstrap.php';

use App\Admin\EnvCheck;
use App\Content\ContentException;
use App\Content\ContentRepository;
use App\Domain\Variant;
use App\Infra\Config;
use App\Infra\Db;
use App\Scoring\KeyRepository;

$fail = 0;
$check = static function (string $label, bool $ok, string $hint = '', bool $optional = false) use (&$fail): void {
    echo ($ok ? '[ok]   ' : ($optional ? '[info] ' : '[FEHLT] ')) . $label . ($ok || $hint === '' ? '' : ' – ' . $hint) . "\n";
    if (!$ok && !$optional) {
        $fail++;
    }
};
foreach (EnvCheck::platform() as $c) {
    $check($c['label'], $c['ok'], $c['hint'], !$c['required']);
}
$check('app/config.php vorhanden', is_file(Config::rootDir() . '/app/config.php') || getenv('VFA_CONFIG') !== false);
$check('SEED_SECRET gesetzt (>= 32 Zeichen)', strlen(Config::string('SEED_SECRET')) >= 32);
$check('TIMEZONE gültig', in_array(Config::string('TIMEZONE', 'Europe/Berlin'), DateTimeZone::listIdentifiers(), true));
$storage = Config::storageDir();
$check('STORAGE_DIR beschreibbar (' . $storage . ')', is_dir($storage) && is_writable($storage));
$docroot = Config::rootDir() . '/public';
$real = realpath($storage) ?: $storage;
$check('STORAGE_DIR außerhalb von public/', !str_starts_with($real, realpath($docroot) ?: $docroot));
$data = Config::dataDir();
$check('DATA_DIR lesbar (' . $data . ')', is_dir($data) && is_readable($data));
$check('DATA_DIR außerhalb von public/', !str_starts_with(realpath($data) ?: $data, realpath($docroot) ?: $docroot));
try {
    Db::pdo()->query('SELECT 1');
    $check('Datenbankverbindung', true);
} catch (Throwable $e) {
    $check('Datenbankverbindung', false, $e->getMessage());
}
$repo = new ContentRepository();
foreach (Variant::ALL as $v) {
    try {
        $repo->load($v);
        (new KeyRepository($repo))->load($v);
        $check('Inhalt und Schlüssel Variante ' . $v, true);
    } catch (ContentException $e) {
        $check('Inhalt und Schlüssel Variante ' . $v, false, implode('; ', array_slice($e->errors, 0, 3)));
    }
}
echo $fail === 0 ? "\nAlles in Ordnung.\n" : "\n{$fail} Problem(e) gefunden.\n";
exit($fail === 0 ? 0 : 1);

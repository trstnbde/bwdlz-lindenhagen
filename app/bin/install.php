<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Installer (CLI variant of /install).
//   php app/bin/install.php                 interactive first-time setup
//   php app/bin/install.php --write-htaccess  (re)write the root .htaccess (used on every deployment)
//   php app/bin/install.php --token          print the one-time token for the web installer

require __DIR__ . '/bootstrap.php';

use App\Admin\EnvCheck;
use App\Admin\Installer;
use App\Infra\Config;

$opt = cli_options($argv);

if (isset($opt['write-htaccess'])) {
    $file = Installer::isInstalled() ? Config::string('BASIC_AUTH_FILE') : '';
    Installer::writeRootHtaccess($file === '' ? null : $file);
    echo $file === '' || !is_file($file)
        ? "Wurzel-.htaccess geschrieben (ohne Verzeichnisschutz).\n"
        : "Wurzel-.htaccess mit Verzeichnisschutz geschrieben.\n";
    exit(0);
}

if (Installer::isInstalled()) {
    fwrite(STDERR, "Die Anwendung ist bereits eingerichtet (app/config.php existiert).\n");
    exit(1);
}

if (isset($opt['token'])) {
    echo Installer::ensureToken() . "\n";
    exit(0);
}

// Environment first: stop on missing requirements (same checks as step 1 of the web installer).
$checks = EnvCheck::platform();
foreach ($checks as $c) {
    echo ($c['ok'] ? '[ok]   ' : ($c['required'] ? '[FEHLT] ' : '[info] ')) . $c['label'] . ($c['ok'] || $c['hint'] === '' ? '' : ' – ' . $c['hint']) . "
";
}
if (EnvCheck::blocking($checks)) {
    fwrite(STDERR, "Die Voraussetzungen sind nicht erfüllt.
");
    exit(1);
}

$d = Installer::defaults();
$ask = static function (string $label, string $default = '', bool $hidden = false): string {
    $v = cli_prompt($label . ($default !== '' ? " [{$default}]" : ''), $hidden);

    return $v === '' ? $default : $v;
};
$in = [
    'db_host' => $ask('Datenbank-Server', $d['db_host']),
    'db_port' => $ask('Datenbank-Port', $d['db_port']),
    'db_name' => $ask('Datenbankname'),
    'db_user' => $ask('Datenbank-Benutzer'),
    'db_pass' => $ask('Datenbank-Passwort', '', true),
    'private_dir' => $ask('Privates Verzeichnis (außerhalb des Webverzeichnisses)', $d['private_dir']),
    'timezone' => $ask('Zeitzone', $d['timezone']),
    'allowed_ips' => $ask('Erlaubte IP-Adressen des IT-Raums (optional)'),
    'auth_user' => $ask('Benutzername Verzeichnisschutz (.htaccess, optional – leer = kein Verzeichnisschutz)'),
    'auth_password' => $ask('Passwort Verzeichnisschutz (nur falls Benutzername gesetzt, mind. 12 Zeichen)', '', true),
    'lead_password' => $ask('Passwort für "Testleitung" (mind. 12 Zeichen)', '', true),
    'lead_password_confirm' => $ask('Passwort für "Testleitung" wiederholen', '', true),
    'legal_terms_url' => $ask('URL Nutzungsbedingungen (optional)'),
    'legal_privacy_url' => $ask('URL Datenschutzerklärung (optional)'),
    'legal_imprint_url' => $ask('URL Impressum (optional)'),
];
$errors = Installer::install($in);
if ($errors !== []) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}
echo "Installation abgeschlossen. Anmeldung unter /admin mit dem Benutzer \"" . Installer::LEAD_USER . "\".\n";

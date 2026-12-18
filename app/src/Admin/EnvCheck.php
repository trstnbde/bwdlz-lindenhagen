<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

/**
 * Checks of the hosting environment, shared by the web installer (step 1), app/bin/install.php
 * and app/bin/check-env.php. Each check: label, ok, required (a failed required check blocks the
 * installation), hint (shown when not ok).
 */
final class EnvCheck
{
    public const MIN_PHP = '8.2.0';

    /**
     * Checks that need no configuration (before the installation).
     *
     * @param array<string, mixed> $server $_SERVER of the current request (empty on the CLI)
     * @return list<array{label: string, ok: bool, required: bool, hint: string}>
     */
    public static function platform(array $server = []): array
    {
        $root = Installer::root();
        $out = [];
        $add = static function (string $label, bool $ok, bool $required, string $hint = '') use (&$out): void {
            $out[] = ['label' => $label, 'ok' => $ok, 'required' => $required, 'hint' => $hint];
        };
        $add('PHP ' . self::MIN_PHP . ' oder neuer (vorhanden: ' . PHP_VERSION . ')', version_compare(PHP_VERSION, self::MIN_PHP, '>='), true, 'Bitte in der Hosting-Verwaltung eine neuere PHP-Version wählen.');
        foreach (['pdo_mysql' => 'Datenbankzugriff', 'json' => 'JSON', 'mbstring' => 'Zeichenketten', 'openssl' => 'Zufallszahlen und TLS'] as $ext => $what) {
            $add('Erweiterung ' . $ext . ' (' . $what . ')', \extension_loaded($ext), true, 'Erweiterung in der PHP-Konfiguration aktivieren.');
        }
        $add('Erweiterung sodium (Passwörter mit Argon2id)', \defined('PASSWORD_ARGON2ID'), false, 'Ohne sodium wird bcrypt verwendet.');
        $add('Erweiterung apcu (Zwischenspeicher)', \extension_loaded('apcu'), false, 'Ohne APCu werden Inhalte bei jedem Aufruf geprüft (langsamer, aber funktionsfähig).');
        $add('Erweiterung fileinfo (Prüfung hochgeladener PDFs)', \function_exists('mime_content_type'), false, 'Hochgeladene PDFs werden dann nur an der Dateisignatur erkannt.');
        $add('Programmverzeichnis app/ beschreibbar (für app/config.php)', is_writable($root . '/app'), true, 'Schreibrechte für den Webserver-Benutzer auf ' . $root . '/app setzen.');
        $add('Wurzelverzeichnis beschreibbar (für die Wurzel-.htaccess)', is_writable($root), false, 'Die .htaccess im Wurzelverzeichnis kann dann nicht geschrieben werden; unter Apache bitte von Hand anlegen.');
        $add('Beispielinhalte vorhanden (data/sample)', glob($root . '/data/sample/content.*.json') !== [], true, 'Das Verzeichnis data/sample fehlt im Paket.');
        if ($server !== []) {
            $https = (($server['HTTPS'] ?? '') !== '' && ($server['HTTPS'] ?? '') !== 'off') || ($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
            $add('Aufruf über HTTPS', $https, false, 'Ohne HTTPS funktionieren Service Worker und sichere Cookies nicht. Bitte ein Zertifikat einrichten.');
            $add('Webserver: ' . self::serverName($server), true, false);
        }

        return $out;
    }

    /** @param array<string, mixed> $server */
    public static function serverName(array $server): string
    {
        $sw = strtolower((string) ($server['SERVER_SOFTWARE'] ?? ''));

        return match (true) {
            str_contains($sw, 'litespeed') => 'LiteSpeed / OpenLiteSpeed',
            str_contains($sw, 'apache') => 'Apache',
            str_contains($sw, 'nginx') => 'nginx',
            str_contains($sw, 'php') && str_contains($sw, 'development') => 'PHP-Entwicklungsserver',
            $sw === '' => 'unbekannt',
            default => (string) $server['SERVER_SOFTWARE'],
        };
    }

    /** @param list<array{label: string, ok: bool, required: bool, hint: string}> $checks */
    public static function blocking(array $checks): bool
    {
        foreach ($checks as $c) {
            if ($c['required'] && !$c['ok']) {
                return true;
            }
        }

        return false;
    }
}

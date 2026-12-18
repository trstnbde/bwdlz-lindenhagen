<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

use App\Infra\Clock;
use App\Infra\Config;
use App\Infra\Db;
use App\Infra\Migrator;

/**
 * First-start installer (web and CLI): asks for all configuration data, writes the
 * private configuration outside the document root, the Basic Auth password file and
 * the root .htaccess, runs the migrations and creates the user "Testleitung".
 */
final class Installer
{
    public const LEAD_USER = 'Testleitung';

    public static function root(): string
    {
        return Config::rootDir();
    }

    public static function stubPath(): string
    {
        return self::root() . '/app/config.php';
    }

    public static function tokenPath(): string
    {
        return self::root() . '/app/install.token';
    }

    public static function isInstalled(): bool
    {
        return is_file(self::stubPath()) || getenv('VFA_CONFIG') !== false;
    }

    /** Creates the one-time install token (readable only via SSH: app/ is not served). */
    public static function ensureToken(): string
    {
        $file = self::tokenPath();
        if (!is_file($file)) {
            file_put_contents($file, bin2hex(random_bytes(12)) . "\n");
            @chmod($file, 0o600);
        }

        return trim((string) file_get_contents($file));
    }

    public static function checkToken(string $given): bool
    {
        $file = self::tokenPath();

        return is_file($file) && hash_equals(trim((string) file_get_contents($file)), trim($given));
    }

    public static function homeDir(): string
    {
        $home = getenv('HOME');
        if (!\is_string($home) || $home === '') {
            if (\function_exists('posix_getpwuid') && \function_exists('posix_geteuid')) {
                $pw = posix_getpwuid(posix_geteuid());
                $home = \is_array($pw) ? $pw['dir'] : '';
            }
        }

        return $home !== '' && $home !== false ? rtrim($home, '/') : \dirname(self::root(), 2);
    }

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            'db_host' => 'localhost',
            'db_port' => '3306',
            'db_name' => '',
            'db_user' => '',
            'private_dir' => self::homeDir() . '/vfa',
            'timezone' => 'Europe/Berlin',
            'allowed_ips' => '',
            'auth_user' => '',
            'legal_terms_url' => '',
            'legal_privacy_url' => '',
            'legal_imprint_url' => '',
        ];
    }

    /**
     * Validates the installer input without touching the database or the file system.
     *
     * @param array<string, string> $in
     * @return list<string> error messages
     */
    public static function validate(array $in): array
    {
        $errors = [];
        $get = static fn (string $k): string => trim($in[$k] ?? '');
        $private = rtrim($get('private_dir'), '/');
        foreach (['db_host', 'db_name', 'db_user', 'private_dir'] as $k) {
            if ($get($k) === '') {
                $errors[] = 'Bitte füllen Sie das Feld „' . $k . '“ aus.';
            }
        }
        $port = $get('db_port') === '' ? '3306' : $get('db_port');
        if (preg_match('/^\d{2,5}$/', $port) !== 1) {
            $errors[] = 'Ungültiger Datenbank-Port.';
        }
        $withAuth = $get('auth_user') !== '';
        if ($withAuth && preg_match('/^[A-Za-z0-9._-]{3,64}$/', $get('auth_user')) !== 1) {
            $errors[] = 'Der Benutzername für den Verzeichnisschutz darf nur A–Z, a–z, 0–9, . _ - enthalten (3–64 Zeichen).';
        }
        if ($withAuth && mb_strlen($in['auth_password'] ?? '') < 12) {
            $errors[] = 'Das Passwort für den Verzeichnisschutz muss mindestens 12 Zeichen haben.';
        }
        if (mb_strlen($in['lead_password'] ?? '') < 12) {
            $errors[] = 'Das Passwort für „' . self::LEAD_USER . '“ muss mindestens 12 Zeichen haben.';
        }
        if (!\in_array($get('timezone'), \DateTimeZone::listIdentifiers(), true)) {
            $errors[] = 'Unbekannte Zeitzone.';
        }
        foreach (array_keys(Settings::LEGAL) as $k) {
            if (!Settings::validUrl($get($k))) {
                $errors[] = 'Ungültige Adresse bei „' . $k . '“ (http:// oder https:// erforderlich).';
            }
        }
        $publicReal = realpath(self::root() . '/public') ?: self::root() . '/public';
        if ($private !== '' && (str_starts_with($private . '/', self::root() . '/') || str_starts_with($private . '/', $publicReal . '/'))) {
            $errors[] = 'Das private Verzeichnis muss außerhalb des Programmverzeichnisses liegen.';
        }

        if (isset($in['lead_password_confirm']) && $in['lead_password_confirm'] !== ($in['lead_password'] ?? '')) {
            $errors[] = 'Die beiden Passwörter für „' . self::LEAD_USER . '“ stimmen nicht überein.';
        }

        return $errors;
    }

    /** @param array<string, string> $in */
    public static function dsn(array $in): string
    {
        $port = trim($in['db_port'] ?? '') === '' ? '3306' : trim($in['db_port']);

        return 'mysql:host=' . trim($in['db_host'] ?? '') . ';port=' . $port . ';dbname=' . trim($in['db_name'] ?? '') . ';charset=utf8mb4';
    }

    /**
     * @param array<string, string> $in
     * @throws \PDOException
     */
    public static function connect(array $in): \PDO
    {
        $pdo = new \PDO(self::dsn($in), trim($in['db_user'] ?? ''), $in['db_pass'] ?? '', [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC, \PDO::ATTR_TIMEOUT => 5]);
        $pdo->exec("SET NAMES utf8mb4, time_zone = '+00:00'");

        return $pdo;
    }

    /**
     * "Verbindung testen" in the web installer: database and private directory.
     *
     * @param array<string, string> $in
     * @return array{db: array{ok: bool, message: string}, dir: array{ok: bool, message: string}}
     */
    public static function probe(array $in): array
    {
        try {
            $pdo = self::connect($in);
            $q1 = $pdo->query('SELECT VERSION()');
            $q2 = $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()');
            $version = $q1 !== false ? (string) $q1->fetchColumn() : '?';
            $tables = $q2 !== false ? (int) $q2->fetchColumn() : 0;
            $db = ['ok' => true, 'message' => 'Verbindung hergestellt (' . $version . ', ' . $tables . ' Tabellen vorhanden).'];
        } catch (\PDOException $e) {
            $db = ['ok' => false, 'message' => 'Keine Verbindung: ' . $e->getMessage()];
        }
        $private = rtrim(trim($in['private_dir'] ?? ''), '/');
        $root = self::root();
        if ($private === '' || str_starts_with($private . '/', $root . '/')) {
            $dir = ['ok' => false, 'message' => 'Das private Verzeichnis muss außerhalb des Programmverzeichnisses liegen.'];
        } elseif (is_dir($private)) {
            $dir = is_writable($private)
                ? ['ok' => true, 'message' => 'Verzeichnis vorhanden und beschreibbar.']
                : ['ok' => false, 'message' => 'Verzeichnis vorhanden, aber nicht beschreibbar.'];
        } else {
            $parent = \dirname($private);
            $dir = is_dir($parent) && is_writable($parent)
                ? ['ok' => true, 'message' => 'Verzeichnis wird bei der Installation angelegt.']
                : ['ok' => false, 'message' => 'Übergeordnetes Verzeichnis ' . $parent . ' fehlt oder ist nicht beschreibbar.'];
        }

        return ['db' => $db, 'dir' => $dir];
    }

    /**
     * Validates input and performs the installation.
     *
     * @param array<string, string> $in
     * @return list<string> error messages (empty on success)
     */
    public static function install(array $in): array
    {
        $errors = self::validate($in);
        if ($errors !== []) {
            return $errors;
        }
        $get = static fn (string $k): string => trim($in[$k] ?? '');
        $withAuth = $get('auth_user') !== '';
        $private = rtrim($get('private_dir'), '/');

        $dsn = self::dsn($in);
        try {
            $pdo = self::connect($in);
        } catch (\PDOException $e) {
            return ['Keine Verbindung zur Datenbank: ' . $e->getMessage()];
        }

        // Directories
        $dirs = [$private, $private . '/data', $private . '/storage', $private . '/storage/pdfs', $private . '/storage/backups', $private . '/storage/logs', $private . '/storage/sessions'];
        foreach ($dirs as $d) {
            if (!is_dir($d) && !@mkdir($d, 0o700, true) && !is_dir($d)) {
                return ['Verzeichnis kann nicht angelegt werden: ' . $d];
            }
        }
        // Content: start with the sample content if the data directory is empty.
        if (glob($private . '/data/content.*.json') === []) {
            foreach (glob(self::root() . '/data/sample/*.json') ?: [] as $f) {
                copy($f, $private . '/data/' . basename($f));
            }
        }

        // Optional Basic Auth password file (bcrypt, understood by Apache 2.4).
        // Apache itself must read this file; on shared hosting it cannot enter the home directory,
        // so it lives in app/ (denied by .htaccess, never served).
        $htpasswd = '';
        if ($withAuth) {
            $htpasswd = (realpath(self::root()) ?: self::root()) . '/app/.htpasswd';
            file_put_contents($htpasswd, $get('auth_user') . ':' . password_hash((string) $in['auth_password'], PASSWORD_BCRYPT) . "\n");
            @chmod($htpasswd, 0o644);
        }

        $config = [
            'DB_DSN' => $dsn,
            'DB_USER' => $get('db_user'),
            'DB_PASS' => (string) ($in['db_pass'] ?? ''),
            'DATA_DIR' => $private . '/data',
            'STORAGE_DIR' => $private . '/storage',
            'SEED_SECRET' => bin2hex(random_bytes(32)),
            'ALLOWED_EXAM_IPS' => $get('allowed_ips'),
            'TIMEZONE' => $get('timezone'),
            'BASIC_AUTH_FILE' => $htpasswd,
        ];
        $configFile = $private . '/config.php';
        $php = "<?php\n\ndeclare(strict_types=1);\n\n// Generated by the installer on " . gmdate('Y-m-d H:i') . " UTC. Not part of the repository.\nreturn " . var_export($config, true) . ";\n";
        file_put_contents($configFile, $php);
        @chmod($configFile, 0o600);
        file_put_contents(self::stubPath(), "<?php\n\ndeclare(strict_types=1);\n\nreturn require " . var_export($configFile, true) . ";\n");
        @chmod(self::stubPath(), 0o600);

        Config::set($config);
        Db::set($pdo);
        Migrator::run();

        $existing = Db::one('SELECT id FROM admin_users WHERE username = ?', [self::LEAD_USER]);
        if ($existing === null) {
            Service::createUser(self::LEAD_USER, (string) $in['lead_password'], 'testleitung');
        } else {
            Db::exec("UPDATE admin_users SET password_hash = ?, role = 'testleitung' WHERE id = ?", [Auth::hashPassword((string) $in['lead_password']), $existing['id']]);
        }
        foreach (array_keys(Settings::LEGAL) as $k) {
            Settings::set($k, $get($k));
        }
        self::writeRootHtaccess($htpasswd === '' ? null : $htpasswd);
        @unlink(self::tokenPath());
        Audit::log('install', ['at' => Clock::toDb(Clock::now()), 'private_dir' => $private], 'installer');

        return [];
    }

    /** Renders the root .htaccess, with Basic Auth when a password file is configured. */
    public static function writeRootHtaccess(?string $htpasswd): void
    {
        $tpl = (string) file_get_contents(self::root() . '/app/templates/htaccess.root.dist');
        $auth = '# Basic Auth: not configured yet (run the installer)';
        if ($htpasswd !== null && $htpasswd !== '' && is_file($htpasswd)) {
            $path = str_replace('"', '', $htpasswd);
            $auth = "# Password protection of the whole app (HTTP Basic Auth, only over HTTPS)\n"
                . "<If \"%{HTTPS} == 'on' || req('X-Forwarded-Proto') == 'https'\">\n"
                . "    AuthType Basic\n"
                . "    AuthName \"BwDLZ Lindenhagen\"\n"
                . "    AuthUserFile \"{$path}\"\n"
                . "    Require valid-user\n"
                . "</If>";
        }
        file_put_contents(self::root() . '/.htaccess', str_replace('{{BASIC_AUTH}}', $auth, $tpl));
    }
}

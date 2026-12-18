<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

use App\Http\Middleware;
use App\Http\Request;
use App\Infra\Clock;
use App\Infra\Config;
use App\Infra\Db;
use App\Infra\Logger;

/**
 * Admin login (user name + password), session handling, CSRF and roles.
 */
final class Auth
{
    public const SESSION_NAME = 'VFAADMIN';
    public const LIFETIME = 8 * 3600;
    public const ROLES = ['aufsicht', 'testleitung'];

    /** @var array<string, mixed>|null */
    private static ?array $user = null;

    public static function start(Request $req): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $dir = Config::storageDir() . '/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0o700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) self::LIFETIME);
        session_name(self::SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/admin',
            'secure' => $req->isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_cache_limiter('');
        session_start();
        if (isset($_SESSION['login_at']) && time() - (int) $_SESSION['login_at'] > self::LIFETIME) {
            self::logout();
            session_start();
        }
    }

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $id = $_SESSION['uid'] ?? null;
        if (!\is_int($id)) {
            return null;
        }
        self::$user = Db::one('SELECT id, username, role FROM admin_users WHERE id = ?', [$id]);

        return self::$user;
    }

    public static function role(): ?string
    {
        $u = self::user();

        return $u === null ? null : (string) $u['role'];
    }

    public static function isLead(): bool
    {
        return self::role() === 'testleitung';
    }

    public static function csrf(): string
    {
        if (!isset($_SESSION['csrf']) || !\is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf'];
    }

    public static function checkCsrf(Request $req): bool
    {
        $sent = $req->post['_csrf'] ?? $req->header('x-csrf-token');

        return \is_string($sent) && isset($_SESSION['csrf']) && \is_string($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
    }

    /** Returns null on success or an error message key. */
    public static function attempt(Request $req, string $username, string $password): ?string
    {
        if (!Middleware::rateLimit('login|' . $req->ip, 10, 900) || !Middleware::rateLimit('login-user|' . strtolower($username), 10, 900)) {
            return 'login.rate_limited';
        }
        $row = Db::one('SELECT * FROM admin_users WHERE username = ?', [$username]);
        // Always run password_verify to keep timing similar.
        $hash = $row !== null ? (string) $row['password_hash'] : '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHQ$1nG3vE7o1wL1jY4CwH8bq0m3x0p3Vw0Gm0aQkqgk0iU';
        $okPw = password_verify($password, $hash);
        if ($row === null || !$okPw) {
            Logger::warning('admin login failed', ['user' => substr($username, 0, 64)]);

            return 'login.failed';
        }
        if (password_needs_rehash($hash, self::algo())) {
            Db::exec('UPDATE admin_users SET password_hash = ? WHERE id = ?', [password_hash($password, self::algo()), $row['id']]);
        }
        session_regenerate_id(true);
        $_SESSION = ['uid' => (int) $row['id'], 'login_at' => time()];
        Db::exec('UPDATE admin_users SET last_login = ? WHERE id = ?', [Clock::toDb(Clock::now()), $row['id']]);
        self::$user = null;
        Audit::log('login', []);

        return null;
    }

    public static function algo(): string
    {
        return \defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, self::algo());
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name() ?: self::SESSION_NAME, '', [
                'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict',
            ]);
            session_destroy();
        }
        self::$user = null;
    }
}

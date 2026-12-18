<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Http;

use App\Infra\Config;
use App\Infra\Db;

/**
 * Cross-cutting concerns: security headers, no-store, rate limiting, IP allow list.
 */
final class Middleware
{
    public const CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; font-src 'self'; "
        . "connect-src 'self'; worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'none'; "
        . "form-action 'self'; frame-ancestors 'none'";

    public static function securityHeaders(Response $res): Response
    {
        $defaults = [
            'Content-Security-Policy' => self::CSP,
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
        foreach ($defaults as $k => $v) {
            if (!isset($res->headers[$k])) {
                $res->headers[$k] = $v;
            }
        }

        return $res;
    }

    /** Dynamic responses must never be cached (browser, Varnish, service worker). */
    public static function noStore(Response $res): Response
    {
        $res->headers['Cache-Control'] = 'no-store, private, max-age=0';
        $res->headers['Pragma'] = 'no-cache';
        $res->headers['Expires'] = '0';
        $res->headers['Vary'] = 'Authorization, X-Exam-Token, Cookie';
        $res->headers['Surrogate-Control'] = 'no-store';

        return $res;
    }

    /**
     * Fixed-window rate limit stored in the database.
     * Returns true when the request is allowed.
     */
    public static function rateLimit(string $key, int $max, int $windowSeconds): bool
    {
        $now = time();
        $window = $now - ($now % $windowSeconds);
        $hashed = hash('sha256', $key);
        Db::exec(
            'INSERT INTO rate_limits (`key`, window_start, count) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE count = IF(window_start = VALUES(window_start), count + 1, 1), window_start = VALUES(window_start)',
            [$hashed, $window],
        );
        $count = (int) Db::value('SELECT count FROM rate_limits WHERE `key` = ?', [$hashed]);

        return $count <= $max;
    }

    public static function examIpAllowed(Request $req): bool
    {
        $list = trim(Config::string('ALLOWED_EXAM_IPS'));
        if ($list === '') {
            return true;
        }
        foreach (preg_split('/[\s,]+/', $list) ?: [] as $ip) {
            if ($ip !== '' && $ip === $req->ip) {
                return true;
            }
        }

        return false;
    }
}

<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

use App\Infra\Clock;
use App\Infra\Db;

/**
 * Key/value settings editable in the admin backend (legal links).
 */
final class Settings
{
    public const LEGAL = [
        'legal_terms_url' => 'terms',
        'legal_privacy_url' => 'privacy',
        'legal_imprint_url' => 'imprint',
    ];

    /** @return array<string, string> */
    public static function all(): array
    {
        $out = array_fill_keys(array_keys(self::LEGAL), '');
        try {
            foreach (Db::all('SELECT `key`, value FROM settings') as $r) {
                $out[(string) $r['key']] = (string) ($r['value'] ?? '');
            }
        } catch (\PDOException) {
            // table missing before migration 003
        }

        return $out;
    }

    public static function set(string $key, string $value): void
    {
        Db::exec(
            'INSERT INTO settings (`key`, value, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
            [$key, $value, Clock::toDb(Clock::now())],
        );
    }

    /** Only absolute http(s) URLs or an empty string are allowed. */
    public static function validUrl(string $url): bool
    {
        if ($url === '') {
            return true;
        }
        if (filter_var($url, FILTER_VALIDATE_URL) === false || \strlen($url) > 500) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return \in_array($scheme, ['http', 'https'], true);
    }

    /** @return array{terms: string, privacy: string, imprint: string} */
    public static function legalLinks(): array
    {
        $all = self::all();
        $out = ['terms' => '', 'privacy' => '', 'imprint' => ''];
        foreach (self::LEGAL as $key => $name) {
            $out[$name] = self::validUrl($all[$key] ?? '') ? ($all[$key] ?? '') : '';
        }

        return $out;
    }
}

<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Infra;

/**
 * Small cache facade: APCu when available, otherwise per-request memory.
 */
final class Cache
{
    /** @var array<string, mixed> */
    private static array $local = [];

    private static function apcu(): bool
    {
        return \function_exists('apcu_fetch') && \PHP_SAPI !== 'cli' && (bool) \ini_get('apc.enabled');
    }

    public static function get(string $key): mixed
    {
        if (\array_key_exists($key, self::$local)) {
            return self::$local[$key];
        }
        if (self::apcu()) {
            $ok = false;
            $v = apcu_fetch($key, $ok);
            if ($ok) {
                self::$local[$key] = $v;

                return $v;
            }
        }

        return null;
    }

    public static function set(string $key, mixed $value, int $ttl = 300): void
    {
        self::$local[$key] = $value;
        if (self::apcu()) {
            apcu_store($key, $value, $ttl);
        }
    }

    public static function clear(): void
    {
        self::$local = [];
        if (self::apcu()) {
            apcu_clear_cache();
        }
    }
}

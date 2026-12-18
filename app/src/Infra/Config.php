<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Infra;

/**
 * Application configuration. Reads app/config.php (outside the document root).
 */
final class Config
{
    /** @var array<string, mixed> */
    private static array $values = [];
    private static bool $loaded = false;

    /** @param array<string, mixed> $values */
    public static function set(array $values): void
    {
        self::$values = $values;
        self::$loaded = true;
    }

    public static function rootDir(): string
    {
        return \dirname(__DIR__, 3);
    }

    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        $file = getenv('VFA_CONFIG') ?: self::rootDir() . '/app/config.php';
        $values = is_file($file) ? require $file : [];
        self::$values = \is_array($values) ? $values : [];
        self::$loaded = true;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();

        return self::$values[$key] ?? $default;
    }

    public static function string(string $key, string $default = ''): string
    {
        $v = self::get($key, $default);

        return \is_scalar($v) ? (string) $v : $default;
    }

    public static function dataDir(): string
    {
        return rtrim(self::string('DATA_DIR', self::rootDir() . '/data/sample'), '/\\');
    }

    public static function storageDir(): string
    {
        return rtrim(self::string('STORAGE_DIR', self::rootDir() . '/storage'), '/\\');
    }

    public static function timezone(): \DateTimeZone
    {
        return new \DateTimeZone(self::string('TIMEZONE', 'Europe/Berlin'));
    }
}

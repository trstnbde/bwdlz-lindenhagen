<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Infra;

/**
 * Minimal file logger. Never log answer contents or participant IP addresses.
 */
final class Logger
{
    /** @param array<string, scalar|null> $context */
    public static function log(string $level, string $message, array $context = []): void
    {
        $dir = Config::storageDir() . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0o750, true);
        }
        $line = \sprintf(
            "%s [%s] %s %s\n",
            gmdate('Y-m-d\TH:i:s\Z'),
            strtoupper($level),
            str_replace(["\r", "\n"], ' ', $message),
            $context === [] ? '' : (string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
        @file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    /** @param array<string, scalar|null> $context */
    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    /** @param array<string, scalar|null> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::log('warning', $message, $context);
    }

    /** @param array<string, scalar|null> $context */
    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }
}

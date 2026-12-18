<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Infra;

/**
 * Time source. All stored times are UTC; tests can freeze the clock.
 */
final class Clock
{
    private static ?\DateTimeImmutable $frozen = null;

    public static function freeze(?\DateTimeImmutable $at): void
    {
        self::$frozen = $at;
    }

    public static function now(): \DateTimeImmutable
    {
        return self::$frozen ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public static function nowMs(): int
    {
        return self::toMs(self::now());
    }

    public static function fromMs(int $ms): \DateTimeImmutable
    {
        $sec = intdiv($ms, 1000);
        $milli = $ms - $sec * 1000;
        $d = \DateTimeImmutable::createFromFormat('U.u', \sprintf('%d.%03d000', $sec, $milli), new \DateTimeZone('UTC'));
        if ($d === false) {
            throw new \RuntimeException('Invalid timestamp');
        }

        return $d;
    }

    public static function toMs(\DateTimeImmutable $d): int
    {
        return (int) $d->format('U') * 1000 + intdiv((int) $d->format('u'), 1000);
    }

    /** Parse a DB DATETIME value stored as UTC. */
    public static function parseDb(mixed $v): ?\DateTimeImmutable
    {
        if (!\is_string($v) || $v === '') {
            return null;
        }

        return new \DateTimeImmutable($v, new \DateTimeZone('UTC'));
    }

    public static function toDb(\DateTimeImmutable $d): string
    {
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    public static function local(?\DateTimeImmutable $d, string $format = 'd.m.Y H:i'): string
    {
        return $d === null ? '' : $d->setTimezone(Config::timezone())->format($format);
    }
}

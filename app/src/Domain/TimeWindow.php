<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Domain;

/**
 * Time windows of the three parts. The server is the time source.
 */
final class TimeWindow
{
    public const PARTS = ['1', '2', '3'];

    /** Base durations in seconds. */
    public const BASE = ['1' => 480, '2' => 540, '3' => 420];

    /** Seconds of grace after ends_at during which answers are still accepted. */
    public const GRACE_SECONDS = 10;

    /** Remaining seconds from which the time warning is shown (header colour, warning field). */
    public const WARN_SECONDS = 120;

    /** Seconds of the interstitial page between parts (outside the windows). */
    public const INTERSTITIAL_SECONDS = 10;

    public static function isPart(string $part): bool
    {
        return \in_array($part, self::PARTS, true);
    }

    /**
     * Duration in seconds including the time extension (percent) and an optional
     * scale factor (only for shortened rehearsal runs, 1.0 in production).
     */
    public static function duration(string $part, int $extensionPct = 0, float $scale = 1.0): int
    {
        if (!self::isPart($part)) {
            throw new \InvalidArgumentException('Unknown part ' . $part);
        }
        $ext = max(0, $extensionPct);
        $seconds = self::BASE[$part] * $scale * (100 + $ext) / 100;

        return max(1, (int) ceil(round($seconds, 6)));
    }

    /** Offset of the late message (P_NACH) after the start of part 1, in seconds: 50 % of the window. */
    public static function lateMessageOffset(int $extensionPct = 0, float $scale = 1.0): int
    {
        return intdiv(self::duration('1', $extensionPct, $scale), 2);
    }

    public static function endsAt(\DateTimeImmutable $startedAt, string $part, int $extensionPct = 0, float $scale = 1.0): \DateTimeImmutable
    {
        return $startedAt->modify('+' . self::duration($part, $extensionPct, $scale) . ' seconds');
    }

    /** Is a client timestamp still within the window including grace? */
    public static function accepts(\DateTimeImmutable $endsAt, \DateTimeImmutable $at): bool
    {
        return $at <= $endsAt->modify('+' . self::GRACE_SECONDS . ' seconds');
    }

    /**
     * End of a part finished early by the participant: the reported moment, bounded to
     * [start, now] and, in part 1, not before the late message. Null if finishing is not
     * allowed (part already over, or the late message has not arrived yet).
     */
    public static function earlyEnd(
        \DateTimeImmutable $startedAt,
        \DateTimeImmutable $endsAt,
        ?\DateTimeImmutable $lateAt,
        ?\DateTimeImmutable $clientTs,
        \DateTimeImmutable $now,
    ): ?\DateTimeImmutable {
        if ($now >= $endsAt) {
            return null;
        }
        // small tolerance for the client clock
        if ($lateAt !== null && $now < $lateAt->modify('-2 seconds')) {
            return null;
        }
        $end = $clientTs !== null && $clientTs < $now && $clientTs >= $now->modify('-15 minutes') ? $clientTs : $now;
        if ($end < $startedAt) {
            $end = $startedAt;
        }
        if ($lateAt !== null && $end < $lateAt) {
            $end = $lateAt;
        }
        if ($end > $endsAt) {
            $end = $endsAt;
        }

        return $end;
    }

    public static function next(string $part): ?string
    {
        $i = array_search($part, self::PARTS, true);
        if ($i === false || $i === \count(self::PARTS) - 1) {
            return null;
        }

        return self::PARTS[$i + 1];
    }

    public static function previous(string $part): ?string
    {
        $i = array_search($part, self::PARTS, true);
        if ($i === false || $i === 0) {
            return null;
        }

        return self::PARTS[$i - 1];
    }
}

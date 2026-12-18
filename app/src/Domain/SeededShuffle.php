<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Domain;

/**
 * Deterministic shuffle identical to public/js/shuffle.js (mulberry32 + Fisher-Yates).
 * All arithmetic is done on unsigned 32-bit values held in PHP's 64-bit integers.
 */
final class SeededShuffle
{
    private const MASK = 0xFFFFFFFF;

    /** Math.imul for unsigned 32-bit inputs, result as unsigned 32-bit. */
    public static function imul(int $a, int $b): int
    {
        $a &= self::MASK;
        $b &= self::MASK;
        $al = $a & 0xFFFF;
        $ah = ($a >> 16) & 0xFFFF;
        $bl = $b & 0xFFFF;
        $bh = ($b >> 16) & 0xFFFF;
        $high = (($ah * $bl + $al * $bh) & 0xFFFF) << 16;

        return ($high + $al * $bl) & self::MASK;
    }

    /** FNV-1a 32-bit over the UTF-8 bytes of $s. */
    public static function fnv1a(string $s): int
    {
        $h = 0x811C9DC5;
        $len = \strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $h ^= \ord($s[$i]);
            $h = self::imul($h, 0x01000193);
        }

        return $h & self::MASK;
    }

    /** Seed for a named list, derived from the participant seed. */
    public static function subSeed(int $seed, string $label): int
    {
        return ($seed ^ self::fnv1a($label)) & self::MASK;
    }

    /**
     * Returns a generator of unsigned 32-bit outputs of mulberry32.
     *
     * @return \Closure(): int
     */
    public static function mulberry32(int $seed): \Closure
    {
        $a = $seed & self::MASK;

        return static function () use (&$a): int {
            $a = ($a + 0x6D2B79F5) & self::MASK;
            $t = self::imul($a ^ ($a >> 15), 1 | $a);
            $t = ((($t + self::imul($t ^ ($t >> 7), 61 | $t)) & self::MASK) ^ $t) & self::MASK;

            return ($t ^ ($t >> 14)) & self::MASK;
        };
    }

    /**
     * @template T
     * @param list<T> $items
     * @return list<T>
     */
    public static function shuffle(array $items, int $seed): array
    {
        $next = self::mulberry32($seed);
        for ($i = \count($items) - 1; $i > 0; $i--) {
            // floor(u / 2^32 * (i + 1)) computed exactly
            $j = intdiv($next() * ($i + 1), 4294967296);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return array_values($items);
    }

    /** Participant seed: HMAC-SHA256(id|variant, secret), first 4 bytes as uint32. */
    public static function seedFor(string $id, string $variant, string $secret): int
    {
        $mac = hash_hmac('sha256', $id . '|' . $variant, $secret, true);
        $u = unpack('N', substr($mac, 0, 4));

        return \is_array($u) ? (int) $u[1] : 0;
    }
}

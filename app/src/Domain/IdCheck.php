<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Domain;

/**
 * Three-digit participant IDs: d1 d2 d3 with d3 = (d1 + d2) mod 10. "000" is never issued.
 */
final class IdCheck
{
    public static function isWellFormed(string $id): bool
    {
        if (preg_match('/^[0-9]{3}$/', $id) !== 1) {
            return false;
        }
        $d = array_map('intval', str_split($id));

        return ($d[0] + $d[1]) % 10 === $d[2];
    }

    public static function isIssuable(string $id): bool
    {
        return $id !== '000' && self::isWellFormed($id);
    }

    public static function fromPrefix(int $prefix): string
    {
        if ($prefix < 0 || $prefix > 99) {
            throw new \InvalidArgumentException('Prefix must be 0..99');
        }
        $d1 = intdiv($prefix, 10);
        $d2 = $prefix % 10;

        return \sprintf('%d%d%d', $d1, $d2, ($d1 + $d2) % 10);
    }

    /** @return list<string> all 100 well-formed IDs including 000 */
    public static function all(): array
    {
        return array_map(self::fromPrefix(...), range(0, 99));
    }

    /**
     * Draws $count distinct issuable IDs with random_int(), excluding the given ones.
     *
     * @param list<string> $exclude
     * @return list<string>
     */
    public static function draw(int $count, array $exclude = []): array
    {
        $pool = array_values(array_filter(
            self::all(),
            static fn (string $id): bool => $id !== '000' && !\in_array($id, $exclude, true),
        ));
        if ($count > \count($pool)) {
            throw new \RangeException('Not enough IDs left');
        }
        // Fisher-Yates with a CSPRNG
        for ($i = \count($pool) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$pool[$i], $pool[$j]] = [$pool[$j], $pool[$i]];
        }

        return \array_slice($pool, 0, $count);
    }
}

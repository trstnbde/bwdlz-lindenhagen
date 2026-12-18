<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Domain;

final class Variant
{
    public const ALL = ['A', 'B', 'C'];

    public static function isValid(string $v): bool
    {
        return \in_array($v, self::ALL, true);
    }

    public static function assert(string $v): string
    {
        if (!self::isValid($v)) {
            throw new \InvalidArgumentException('Unknown variant');
        }

        return $v;
    }
}

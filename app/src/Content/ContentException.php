<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Content;

final class ContentException extends \RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly string $fileName, public readonly array $errors)
    {
        parent::__construct($fileName . ': ' . implode('; ', \array_slice($errors, 0, 5)));
    }
}

<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

use App\Infra\Clock;
use App\Infra\Db;

final class Audit
{
    /** @param array<string, mixed> $payload */
    public static function log(string $action, array $payload, ?string $cliUser = null): void
    {
        $u = $cliUser === null ? Auth::user() : null;
        Db::exec(
            'INSERT INTO audit_log (user_id, username, action, payload, created_at) VALUES (?, ?, ?, ?, ?)',
            [
                $u['id'] ?? null,
                $cliUser ?? ($u['username'] ?? null),
                $action,
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                Clock::toDb(Clock::now()),
            ],
        );
    }
}

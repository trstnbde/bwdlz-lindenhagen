<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Creates an admin user.
// Usage: php app/bin/create-admin.php [--username=Testleitung] [--role=testleitung|aufsicht] [--password-stdin]

require __DIR__ . '/bootstrap.php';

use App\Admin\Audit;
use App\Admin\Service;

$opt = cli_options($argv);
$username = is_string($opt['username'] ?? null) ? $opt['username'] : cli_prompt('Benutzername');
$role = is_string($opt['role'] ?? null) ? $opt['role'] : 'testleitung';
$password = isset($opt['password-stdin']) ? trim((string) fgets(STDIN)) : cli_prompt('Passwort (mind. 12 Zeichen)', true);
try {
    Service::createUser($username, $password, $role);
} catch (DomainException) {
    fwrite(STDERR, "Benutzer existiert bereits.\n");
    exit(1);
} catch (InvalidArgumentException) {
    fwrite(STDERR, "Ungültige Eingabe: Benutzername 3–64 Zeichen (A–Z, a–z, 0–9, . _ -), Passwort mind. 12 Zeichen, Rolle aufsicht oder testleitung.\n");
    exit(1);
}
Audit::log('user.create', ['username' => $username, 'role' => $role], 'cli');
echo "Benutzer {$username} ({$role}) angelegt.\n";

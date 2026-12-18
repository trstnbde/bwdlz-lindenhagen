<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php fehlt. Bitte zuerst 'composer install' ausführen.\n");
    exit(1);
}
require $autoload;
date_default_timezone_set('UTC');

/**
 * @param list<string> $argv
 * @return array<string, string|true>
 */
function cli_options(array $argv): array
{
    $out = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/', $arg, $m) === 1) {
            $out[$m[1]] = $m[2] ?? true;
        }
    }

    return $out;
}

function cli_prompt(string $label, bool $hidden = false): string
{
    fwrite(STDOUT, $label . ': ');
    if ($hidden && DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
        shell_exec('stty -echo');
        $v = fgets(STDIN);
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    } else {
        $v = fgets(STDIN);
    }

    return trim((string) $v);
}

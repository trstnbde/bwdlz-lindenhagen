<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Tests;

use App\Admin\EnvCheck;
use App\Admin\Installer;
use PHPUnit\Framework\TestCase;

/** Web and CLI installer: input validation and environment checks (no database needed). */
final class InstallerTest extends TestCase
{
    /** @return array<string, string> */
    private static function valid(): array
    {
        return [
            'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => 'vfa', 'db_user' => 'vfa', 'db_pass' => 'x',
            'private_dir' => \dirname(Installer::root()) . '/vfa-private', 'timezone' => 'Europe/Berlin', 'allowed_ips' => '',
            'auth_user' => '', 'auth_password' => '', 'lead_password' => 'correct horse battery', 'lead_password_confirm' => 'correct horse battery',
            'legal_terms_url' => '', 'legal_privacy_url' => 'https://example.org/datenschutz', 'legal_imprint_url' => '',
        ];
    }

    public function testValidInputHasNoErrors(): void
    {
        self::assertSame([], Installer::validate(self::valid()));
    }

    public function testRejectsBrokenInput(): void
    {
        $cases = [
            'db_name' => '',
            'db_port' => 'abc',
            'timezone' => 'Mars/Olympus',
            'legal_imprint_url' => 'javascript:alert(1)',
            'lead_password' => 'short',
            'lead_password_confirm' => 'something else',
            'private_dir' => Installer::root() . '/storage',
        ];
        foreach ($cases as $field => $value) {
            $in = self::valid();
            $in[$field] = $value;
            self::assertNotSame([], Installer::validate($in), $field);
        }
        $in = self::valid();
        $in['auth_user'] = 'aufsicht';
        $in['auth_password'] = 'kurz';
        self::assertNotSame([], Installer::validate($in), 'basic auth password too short');
    }

    public function testDsnUsesDefaultPortAndUtf8mb4(): void
    {
        $in = self::valid();
        $in['db_port'] = '';
        self::assertSame('mysql:host=localhost;port=3306;dbname=vfa;charset=utf8mb4', Installer::dsn($in));
    }

    public function testEnvironmentChecks(): void
    {
        $checks = EnvCheck::platform(['HTTPS' => 'on', 'SERVER_SOFTWARE' => 'LiteSpeed']);
        $labels = array_column($checks, 'label');
        self::assertNotEmpty(array_filter($labels, static fn (string $l): bool => str_starts_with($l, 'PHP ')));
        self::assertContains('Webserver: LiteSpeed / OpenLiteSpeed', $labels);
        self::assertFalse(EnvCheck::blocking($checks), 'the test environment fulfils all requirements');
        self::assertTrue(EnvCheck::blocking([['label' => 'x', 'ok' => false, 'required' => true, 'hint' => '']]));
        self::assertFalse(EnvCheck::blocking([['label' => 'x', 'ok' => false, 'required' => false, 'hint' => '']]));
        self::assertSame('nginx', EnvCheck::serverName(['SERVER_SOFTWARE' => 'nginx/1.27']));
        self::assertSame('Apache', EnvCheck::serverName(['SERVER_SOFTWARE' => 'Apache/2.4.62 (Debian)']));
    }
}

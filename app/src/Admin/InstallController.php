<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

/**
 * Web installer at /install. Only reachable as long as the app is not configured,
 * and only with the one-time token from app/install.token (readable via SSH).
 */
final class InstallController
{
    public function register(Router $r): void
    {
        $r->add('GET', '/install', fn (Request $q) => $this->form($q));
        $r->add('POST', '/install', fn (Request $q) => $this->submit($q));
        $r->add('POST', '/install/check', fn (Request $q) => $this->check($q));
    }

    private function notFound(): Response
    {
        return Response::html('<!doctype html><meta charset="utf-8"><title>Nicht gefunden</title><p>Nicht gefunden.</p>', 404);
    }

    /**
     * @param array<string, string> $values
     * @param list<string> $errors
     */
    private function render(array $values, array $errors = [], bool $done = false): Response
    {
        $server = $_SERVER;
        $checks = EnvCheck::platform($server);

        return Response::html(View::render('install', [
            'values' => $values, 'errors' => $errors, 'done' => $done,
            'checks' => $checks, 'blocked' => EnvCheck::blocking($checks),
            'server' => EnvCheck::serverName($server),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]), $errors === [] ? 200 : 422);
    }

    /** @return array<string, string> */
    private static function stringInput(Request $req): array
    {
        $in = [];
        foreach ($req->post as $k => $v) {
            if (\is_string($v)) {
                $in[(string) $k] = $v;
            }
        }

        return $in;
    }

    /** "Verbindung testen": database connection and private directory (JSON, token required). */
    private function check(Request $req): Response
    {
        if (Installer::isInstalled()) {
            return $this->notFound();
        }
        $in = self::stringInput($req);
        if (!Installer::checkToken($in['token'] ?? '')) {
            usleep(500000); // slows down guessing; the token itself has 96 bit
            return Response::json(['error' => 'token', 'message' => 'Der Installationsschlüssel ist falsch.'], 403);
        }

        return Response::json(Installer::probe($in));
    }

    private function form(Request $req): Response
    {
        if (Installer::isInstalled()) {
            return $this->notFound();
        }
        Installer::ensureToken();

        return $this->render(Installer::defaults());
    }

    private function submit(Request $req): Response
    {
        if (Installer::isInstalled()) {
            return $this->notFound();
        }
        $in = self::stringInput($req);
        $safe = array_diff_key($in, array_flip(['db_pass', 'auth_password', 'lead_password', 'lead_password_confirm', 'token']));
        $values = array_merge(Installer::defaults(), $safe);
        if (!Installer::checkToken($in['token'] ?? '')) {
            return $this->render($values, ['Der Installationsschlüssel ist falsch. Sie finden ihn per SSH in der Datei app/install.token.']);
        }
        $errors = Installer::install($in);
        if ($errors !== []) {
            return $this->render($values, $errors);
        }

        return $this->render($values, [], true);
    }
}

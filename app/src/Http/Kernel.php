<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Http;

use App\Admin\AdminController;
use App\Admin\InstallController;
use App\Admin\Installer;
use App\Exam\ExamApi;
use App\Infra\Logger;

/**
 * Front controller logic for /api/* and /admin/*.
 */
final class Kernel
{
    public static function router(): Router
    {
        $r = new Router();
        $api = new ExamApi();
        $r->add('GET', '/api/time', $api->time(...));
        $r->add('POST', '/api/session', $api->session(...));
        $r->add('GET', '/api/content', $api->content(...));
        $r->add('GET', '/api/run-status', $api->runStatus(...));
        $r->add('GET', '/api/state', $api->state(...));
        $r->add('POST', '/api/part/{part}/start', $api->startPart(...));
        $r->add('POST', '/api/part/{part}/finish', $api->finishPart(...));
        $r->add('POST', '/api/answers', $api->answers(...));
        $r->add('POST', '/api/submit', $api->submit(...));
        $r->add('POST', '/api/pdf', $api->pdf(...));
        $r->add('GET', '/api/legal', $api->legal(...));
        $r->add('GET', '/api/offline-content', $api->offlineContent(...));
        (new AdminController())->register($r);
        (new InstallController())->register($r);

        return $r;
    }

    public static function handle(Request $req): Response
    {
        try {
            if (!Installer::isInstalled() && !str_starts_with($req->path, '/install')) {
                $res = str_starts_with($req->path, '/api/')
                    ? Response::error('not_installed', 'Die Anwendung ist noch nicht eingerichtet.', 503)
                    : Response::redirect('/install');
            } else {
                $res = self::router()->dispatch($req);
            }
        } catch (\Throwable $e) {
            Logger::error('unhandled exception', [
                'type' => $e::class,
                'message' => substr($e->getMessage(), 0, 300),
                'file' => basename($e->getFile()) . ':' . $e->getLine(),
                'path' => $req->path,
            ]);
            $res = str_starts_with($req->path, '/api/') || str_starts_with($req->path, '/admin/api/')
                ? Response::error('server_error', 'Interner Fehler', 500)
                : Response::html('<!doctype html><meta charset="utf-8"><title>Fehler</title><p>Interner Fehler. Bitte versuchen Sie es erneut.</p>', 500);
        }
        $res = Middleware::securityHeaders($res);
        if (str_starts_with($req->path, '/api/') || str_starts_with($req->path, '/admin') || str_starts_with($req->path, '/install')) {
            $res = Middleware::noStore($res);
        }

        return $res;
    }
}

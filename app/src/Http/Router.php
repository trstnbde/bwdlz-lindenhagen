<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Http;

final class Router
{
    /** @var list<array{string, string, \Closure(Request): Response}> */
    private array $routes = [];

    /** @param \Closure(Request): Response $handler */
    public function add(string $method, string $pattern, \Closure $handler): void
    {
        $regex = '#^' . preg_replace('#\{([a-z]+)\}#', '(?P<$1>[A-Za-z0-9_]+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function dispatch(Request $req): Response
    {
        $allowed = [];
        foreach ($this->routes as [$method, $regex, $handler]) {
            if (preg_match($regex, $req->path, $m) !== 1) {
                continue;
            }
            if ($method !== $req->method && !($method === 'GET' && $req->method === 'HEAD')) {
                $allowed[] = $method;
                continue;
            }
            foreach ($m as $k => $v) {
                if (\is_string($k)) {
                    $req->params[$k] = $v;
                }
            }

            return $handler($req);
        }
        if ($allowed !== []) {
            return Response::error('method_not_allowed', 'Methode nicht erlaubt', 405)
                ->withHeader('Allow', implode(', ', array_unique($allowed)));
        }

        return str_starts_with($req->path, '/api/')
            ? Response::error('not_found', 'Nicht gefunden', 404)
            : Response::html('<!doctype html><meta charset="utf-8"><title>Nicht gefunden</title><p>Nicht gefunden.</p>', 404);
    }
}

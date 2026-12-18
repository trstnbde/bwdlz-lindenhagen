<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Front controller for /api/* and /admin/*. Static files are served by Apache.

if (PHP_SAPI === 'cli-server') {
    // Development: php -S localhost:8080 -t public public/index.php
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if ($path === '/') {
        header('Content-Type: text/html; charset=utf-8');
        readfile(__DIR__ . '/app.html');

        return true;
    }
    if ($path !== '/index.php' && is_file(__DIR__ . $path)) {
        return false;
    }
}

require \dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set('UTC');
ini_set('display_errors', '0');

\App\Http\Kernel::handle(\App\Http\Request::fromGlobals())->send();

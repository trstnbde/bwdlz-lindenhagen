<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

use App\Infra\Config;

/**
 * Renders PHP templates from app/templates. All output must go through e().
 */
final class View
{
    /** @var array<string, string>|null */
    private static ?array $strings = null;

    public static function e(mixed $v): string
    {
        return htmlspecialchars(\is_scalar($v) ? (string) $v : '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /** @param array<string, scalar> $replace */
    public static function t(string $key, array $replace = []): string
    {
        if (self::$strings === null) {
            /** @var array<string, string> $s */
            $s = require Config::rootDir() . '/app/templates/i18n/de.php';
            self::$strings = $s;
        }
        $s = self::$strings[$key] ?? $key;
        foreach ($replace as $k => $v) {
            $s = str_replace('{' . $k . '}', (string) $v, $s);
        }

        return $s;
    }

    /** @param array<string, mixed> $vars */
    public static function render(string $template, array $vars = []): string
    {
        $file = Config::rootDir() . '/app/templates/' . $template . '.php';
        $e = self::e(...);
        $t = self::t(...);
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } finally {
            $out = (string) ob_get_clean();
        }

        return $out;
    }

    /** @param array<string, mixed> $vars */
    public static function page(string $template, array $vars = []): string
    {
        $vars['content'] = self::render($template, $vars);

        return self::render('layout', $vars);
    }
}

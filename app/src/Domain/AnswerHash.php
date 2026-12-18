<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Domain;

/**
 * Canonical JSON of the answers and its SHA-256, identical to public/js/hash.js.
 *
 * Canonical form: an object with every canonical item as key (sorted by byte order),
 * each holding an object of all its fields (sorted), values being a string, a sorted
 * list of strings (multiple choice) or null (no answer). No whitespace.
 */
final class AnswerHash
{
    /**
     * @param array<string, list<string>> $fields item => field names (canonical field list)
     * @param array<string, array<string, mixed>> $answers item => field => value
     */
    public static function canonicalJson(array $fields, array $answers): string
    {
        $out = [];
        $items = array_keys($fields);
        sort($items, SORT_STRING);
        foreach ($items as $item) {
            $names = $fields[$item];
            sort($names, SORT_STRING);
            $obj = [];
            foreach ($names as $f) {
                $obj[$f] = self::normalize($answers[$item][$f] ?? null);
            }
            $out[$item] = $obj;
        }

        return self::encode($out);
    }

    /** @return string|list<string>|null */
    public static function normalize(mixed $v): string|array|null
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (\is_array($v)) {
            $list = array_values(array_map(static fn ($x): string => (string) (\is_scalar($x) ? $x : ''), $v));
            $list = array_values(array_unique($list));
            sort($list, SORT_STRING);

            return $list === [] ? null : $list;
        }

        return \is_scalar($v) ? (string) $v : null;
    }

    public static function encode(mixed $v): string
    {
        if (\is_array($v) && $v === []) {
            return '[]';
        }
        if (\is_array($v) && !array_is_list($v)) {
            $parts = [];
            foreach ($v as $k => $x) {
                $parts[] = self::encode((string) $k) . ':' . self::encode($x);
            }

            return '{' . implode(',', $parts) . '}';
        }
        if (\is_array($v)) {
            return '[' . implode(',', array_map(self::encode(...), $v)) . ']';
        }

        return (string) json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, list<string>> $fields
     * @param array<string, array<string, mixed>> $answers
     */
    public static function hash(array $fields, array $answers): string
    {
        return hash('sha256', self::canonicalJson($fields, $answers));
    }
}

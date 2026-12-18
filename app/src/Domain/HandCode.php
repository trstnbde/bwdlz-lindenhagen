<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Domain;

use App\Content\Schema;

/**
 * Hand-evaluation code: all answers of one participant as a short alphanumeric code with a checksum.
 * Mirrors public/js/handcode.js (shared test vectors in e2e/unit/vectors.mjs and SharedVectorsTest).
 *
 * Packing: one mixed-radix number. Header: version (radix 4), variant (radix 3), ID (radix 1000).
 * Then every answer field in canonical order (Schema::hashFields): single choice = index + 1 in the
 * fixed value list (0 = no answer), multiple choice = bit mask. The payload is written as a fixed
 * number of big-endian bytes; CRC-16/CCITT-FALSE over these bytes is appended as the last digit
 * (radix 65536). The result is written in base 57 (no 0 O o 1 l I) with a fixed length.
 *
 * Big numbers are little-endian byte arrays with small-factor arithmetic only (no gmp/bcmath).
 */
final class HandCode
{
    public const VERSION = 1;
    public const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    private const VARIANTS = ['A', 'B', 'C'];

    /**
     * @param array<string, array<string, mixed>> $answers item => field => value
     * @return string grouped code (blocks of five characters)
     */
    public static function encode(string $variant, string $code, array $answers): string
    {
        $vi = array_search($variant, self::VARIANTS, true);
        if ($vi === false || preg_match('/^\d{3}$/', $code) !== 1) {
            throw new \InvalidArgumentException('handcode: invalid variant or ID');
        }
        $layout = self::layout();
        $digits = [self::VERSION, (int) $vi, (int) $code];
        foreach ($layout as $f) {
            $digits[] = self::digitOf($f, $answers[$f['item']][$f['field']] ?? null);
        }
        $n = [0];
        foreach (self::radices() as $i => $r) {
            $n = self::mulAdd($n, $r, $digits[$i]);
        }
        $crc = self::crc16(self::toBytes($n, self::byteLength()));
        $t = self::mulAdd($n, 65536, $crc);
        $s = '';
        for ($i = 0, $len = self::codeLength(); $i < $len; $i++) {
            [$t, $rem] = self::divMod($t, 57);
            $s = self::ALPHABET[$rem] . $s;
        }

        return implode('-', str_split($s, 5));
    }

    /**
     * @return array{variant: string, code: string, answers: array<string, array<string, string|list<string>>>}
     * @throws \InvalidArgumentException message "format" or "checksum"
     */
    public static function decode(string $text): array
    {
        $s = (string) preg_replace('/[\s\-]+/u', '', $text);
        if (\strlen($s) !== self::codeLength()) {
            throw new \InvalidArgumentException('format');
        }
        $t = [0];
        foreach (str_split($s) as $ch) {
            $i = strpos(self::ALPHABET, $ch);
            if ($i === false) {
                throw new \InvalidArgumentException('format');
            }
            $t = self::mulAdd($t, 57, $i);
        }
        [$n, $crc] = self::divMod($t, 65536);
        $max = [1];
        foreach (self::radices() as $r) {
            $max = self::mulAdd($max, $r, 0);
        }
        if (self::compare($n, $max) >= 0 || self::crc16(self::toBytes($n, self::byteLength())) !== $crc) {
            throw new \InvalidArgumentException('checksum');
        }
        $radices = self::radices();
        $digits = [];
        for ($i = \count($radices) - 1; $i >= 0; $i--) {
            [$n, $d] = self::divMod($n, $radices[$i]);
            $digits[$i] = $d;
        }
        ksort($digits);
        if ($digits[0] !== self::VERSION || !isset(self::VARIANTS[$digits[1]])) {
            throw new \InvalidArgumentException('format');
        }
        $answers = [];
        foreach (self::layout() as $k => $f) {
            $d = $digits[$k + 3];
            $value = null;
            if ($f['multi']) {
                $list = [];
                foreach ($f['values'] as $bit => $v) {
                    if (($d >> $bit) & 1) {
                        $list[] = $v;
                    }
                }
                $value = $list === [] ? null : $list;
            } elseif ($d > 0) {
                $value = $f['values'][$d - 1];
            }
            if ($value !== null) {
                $answers[$f['item']][$f['field']] = $value;
            }
        }

        return ['variant' => self::VARIANTS[$digits[1]], 'code' => str_pad((string) $digits[2], 3, '0', STR_PAD_LEFT), 'answers' => $answers];
    }

    /** Length of the code in characters (without separators). */
    public static function codeLength(): int
    {
        $max = [1];
        foreach (self::radices() as $r) {
            $max = self::mulAdd($max, $r, 0);
        }
        $max = self::mulAdd($max, 65536, 0);
        $len = 0;
        $x = self::subOne($max);
        while (!self::isZero($x)) {
            [$x] = self::divMod($x, 57);
            $len++;
        }

        return $len;
    }

    public static function crc16(string $bytes): int
    {
        $crc = 0xFFFF;
        foreach (str_split($bytes) as $ch) {
            $crc ^= \ord($ch) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000) !== 0 ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
            }
        }

        return $crc;
    }

    /** @return list<array{item: string, field: string, values: list<string>, multi: bool, radix: int}> */
    private static function layout(): array
    {
        $out = [];
        foreach (Schema::hashFields() as $item => $fields) {
            foreach ($fields as $field) {
                $values = Schema::codeValues($item, $field);
                $multi = Schema::isMulti($item, $field);
                $out[] = ['item' => $item, 'field' => $field, 'values' => $values, 'multi' => $multi, 'radix' => $multi ? 2 ** \count($values) : \count($values) + 1];
            }
        }

        return $out;
    }

    /** @return list<int> */
    private static function radices(): array
    {
        return [4, 3, 1000, ...array_column(self::layout(), 'radix')];
    }

    /** @param array{values: list<string>, multi: bool} $f */
    private static function digitOf(array $f, mixed $value): int
    {
        if ($f['multi']) {
            $list = \is_array($value) ? $value : (\is_string($value) && $value !== '' ? [$value] : []);
            $mask = 0;
            foreach ($list as $v) {
                $i = \is_scalar($v) ? array_search((string) $v, $f['values'], true) : false;
                if ($i !== false) {
                    $mask |= 1 << $i;
                }
            }

            return $mask;
        }
        if (\is_array($value)) {
            $value = \count($value) === 1 ? reset($value) : null;
        }
        if (!\is_scalar($value)) {
            return 0;
        }
        $i = array_search((string) $value, $f['values'], true);

        return $i === false ? 0 : $i + 1;
    }

    private static function byteLength(): int
    {
        $max = [1];
        foreach (self::radices() as $r) {
            $max = self::mulAdd($max, $r, 0);
        }
        $x = self::subOne($max);
        $n = 0;
        while (!self::isZero($x)) {
            [$x] = self::divMod($x, 256);
            $n++;
        }

        return max(1, $n);
    }

    // ---------------------------------------------------- small big-number helpers

    /**
     * n * m + a for little-endian byte arrays, m and a < 2^24.
     *
     * @param list<int> $n
     * @return list<int>
     */
    private static function mulAdd(array $n, int $m, int $a): array
    {
        $carry = $a;
        $out = [];
        foreach ($n as $b) {
            $v = $b * $m + $carry;
            $out[] = $v & 0xFF;
            $carry = $v >> 8;
        }
        while ($carry > 0) {
            $out[] = $carry & 0xFF;
            $carry >>= 8;
        }

        return self::trim($out);
    }

    /**
     * @param list<int> $n
     * @return array{0: list<int>, 1: int} quotient, remainder
     */
    private static function divMod(array $n, int $d): array
    {
        $q = array_fill(0, \count($n), 0);
        $rem = 0;
        for ($i = \count($n) - 1; $i >= 0; $i--) {
            $cur = ($rem << 8) | $n[$i];
            $q[$i] = intdiv($cur, $d);
            $rem = $cur % $d;
        }

        return [self::trim($q), $rem];
    }

    /**
     * @param list<int> $n
     * @return list<int>
     */
    private static function subOne(array $n): array
    {
        $out = $n;
        foreach ($out as $i => $b) {
            if ($b > 0) {
                $out[$i] = $b - 1;

                return self::trim($out);
            }
            $out[$i] = 255;
        }

        return [0];
    }

    /** @param list<int> $n */
    private static function isZero(array $n): bool
    {
        return self::trim($n) === [0];
    }

    /**
     * @param list<int> $a
     * @param list<int> $b
     */
    private static function compare(array $a, array $b): int
    {
        $a = self::trim($a);
        $b = self::trim($b);
        if (\count($a) !== \count($b)) {
            return \count($a) <=> \count($b);
        }
        for ($i = \count($a) - 1; $i >= 0; $i--) {
            if ($a[$i] !== $b[$i]) {
                return $a[$i] <=> $b[$i];
            }
        }

        return 0;
    }

    /** @param list<int> $n big-endian bytes of fixed length */
    private static function toBytes(array $n, int $len): string
    {
        $out = '';
        for ($i = $len - 1; $i >= 0; $i--) {
            $out .= \chr($n[$i] ?? 0);
        }

        return $out;
    }

    /**
     * @param array<int, int> $n
     * @return list<int>
     */
    private static function trim(array $n): array
    {
        $n = array_values($n);
        while (\count($n) > 1 && $n[\count($n) - 1] === 0) {
            array_pop($n);
        }

        return $n === [] ? [0] : $n;
    }
}

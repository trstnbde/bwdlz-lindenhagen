<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Scoring;

use App\Content\Schema;

/**
 * Server-side scoring. Pure function of key and final answers.
 */
final class Scorer
{
    /**
     * All fields are scored on the final state. The late message itself is worth 0 points;
     * its effect is captured by the key of the target item (its urgency must be raised).
     *
     * @param array<string, mixed> $key validated key
     * @param array<string, array<string, mixed>> $answers item => field => value (final state)
     * @return array{parts: array{1: int, 2: int, 3: int}, total: int, fields: array<string, array<string, int>>}
     */
    public static function score(array $key, array $answers): array
    {
        /** @var array<string, array<string, array<string, mixed>>> $items */
        $items = $key['items'];
        $parts = ['1' => 0, '2' => 0, '3' => 0];
        $fields = [];
        foreach (Schema::answerFields() as $item => $names) {
            foreach ($names as $field) {
                $pts = self::scoreField($items[$item][$field], $answers[$item][$field] ?? null, Schema::isMulti($item, $field));
                $fields[$item][$field] = $pts;
                $parts[(string) Schema::partOf($item)] += $pts;
            }
        }
        $parts = [1 => $parts[1], 2 => $parts[2], 3 => $parts[3]];

        return ['parts' => $parts, 'total' => $parts[1] + $parts[2] + $parts[3], 'fields' => $fields];
    }

    /** @param array<string, mixed> $spec */
    public static function scoreField(array $spec, mixed $value, bool $multi): int
    {
        $points = (int) $spec['points'];
        if (($spec['type'] ?? null) === 'subset') {
            return self::scoreSubset($spec, $value);
        }
        if ($multi) {
            return self::scoreMulti($spec, $value);
        }
        if (\is_array($value)) {
            $value = \count($value) === 1 ? reset($value) : null;
        }
        if ($value === null || $value === '' || !\is_scalar($value)) {
            return 0;
        }
        $value = (string) $value;
        if (isset($spec['scores']) && \is_array($spec['scores']) && \array_key_exists($value, $spec['scores'])) {
            return min($points, (int) $spec['scores'][$value]);
        }
        $correct = \is_array($spec['correct'] ?? null) ? array_map('strval', $spec['correct']) : [];

        return \in_array($value, $correct, true) ? $points : 0;
    }

    /**
     * Multiple choice: exactly right = full points, exactly one error (one missing correct
     * or one additional wrong element) = oneError points, otherwise 0. Empty answer = 0.
     *
     * @param array<string, mixed> $spec
     */
    public static function scoreMulti(array $spec, mixed $value): int
    {
        $chosen = \is_array($value) ? array_values(array_unique(array_map('strval', array_filter($value, 'is_scalar')))) : [];
        if ($chosen === []) {
            return 0;
        }
        $correct = \is_array($spec['correct'] ?? null) ? array_map('strval', $spec['correct']) : [];
        $errors = \count(array_diff($correct, $chosen)) + \count(array_diff($chosen, $correct));
        if ($errors === 0) {
            return (int) $spec['points'];
        }
        if ($errors === 1) {
            return (int) ($spec['oneError'] ?? 0);
        }

        return 0;
    }

    /**
     * "Defensible set": full points when at least one value is chosen and every chosen value is in
     * the key, otherwise 0. A single value (answer from before the field became multiple choice)
     * counts as a list with one element.
     *
     * @param array<string, mixed> $spec
     */
    public static function scoreSubset(array $spec, mixed $value): int
    {
        if (\is_scalar($value) && (string) $value !== '') {
            $value = [(string) $value];
        }
        $chosen = \is_array($value) ? array_values(array_unique(array_map('strval', array_filter($value, 'is_scalar')))) : [];
        if ($chosen === []) {
            return 0;
        }
        $correct = \is_array($spec['correct'] ?? null) ? array_map('strval', $spec['correct']) : [];

        return array_diff($chosen, $correct) === [] ? (int) $spec['points'] : 0;
    }

    /**
     * Maximum points per item field (for the solution sheet and item analysis).
     *
     * @param array<string, mixed> $key
     * @return array<string, array<string, int>>
     */
    public static function maxPoints(array $key): array
    {
        $out = [];
        foreach (Schema::answerFields() as $item => $names) {
            foreach ($names as $field) {
                $out[$item][$field] = (int) ($key['items'][$item][$field]['points'] ?? 0);
            }
        }

        return $out;
    }
}

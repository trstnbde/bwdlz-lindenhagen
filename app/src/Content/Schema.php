<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Content;

/**
 * Canonical items and fields. Mirrors public/js/schema.js.
 *
 * Part 1 (Postkorb): 1-01 … 1-10, late message 1-N (0 points, affects the key of its target item)
 * Part 2 (Antragsbearbeitung): 2-1 … 2-5, amounts for 2-1 and 2-2
 * Part 3 (Angebotsvergleich): 3-1 … 3-5, 3-1 is multiple choice
 */
final class Schema
{
    public const P_ITEMS = ['1-01', '1-02', '1-03', '1-04', '1-05', '1-06', '1-07', '1-08', '1-09', '1-10'];
    public const P_FIELDS = ['klasse', 'zustaendigkeit', 'schritt'];
    public const LATE_ITEM = '1-N';
    /** Field of the late-message target that must be raised (scored on the final state). */
    public const URGENCY_FIELD = 'klasse';
    public const F_ITEMS = ['2-1', '2-2', '2-3', '2-4', '2-5'];
    public const F_FIELDS = ['entscheidung', 'nummer', 'unterlage'];
    public const F_AMOUNT_FIELD = 'betrag';
    public const F_AMOUNT_ITEMS = ['2-1', '2-2'];
    public const V_ITEMS = ['3-1', '3-2', '3-3', '3-4', '3-5'];
    public const V_FIELD = 'auswahl';
    public const V_MULTI = ['3-1'];
    /** Part 2 field with multiple choice ("Maßgebliche Nummer der Richtlinie"). */
    public const F_MULTI_FIELD = 'nummer';

    /**
     * Fixed value lists per field, independent of the content order. Used by the hand-evaluation
     * code (HandCode); the content options of every variant must be a subset of these lists.
     */
    public const CODE_VALUES = [
        'klasse' => ['sofort', 'heute', 'diese_woche', 'ablegen'],
        'zustaendigkeit' => ['sg1', 'sg2', 'sg3', 'keine'],
        'schritt' => ['selbst', 'weiterleiten', 'unterlagen_anfordern', 'termin_verschieben', 'ablegen'],
        'entscheidung' => ['bewilligen', 'ablehnen', 'nachfordern'],
        'nummer' => ['1', '2', '3', '4', '5', '6'],
        'unterlage' => ['antrag', 'anlage1', 'anlage2', 'fehlt'],
        'betrag' => ['b1', 'b2', 'b3', 'b4'],
        'auswahl' => ['a', 'b', 'c', 'd'],
        'auswahl_amount' => ['g1', 'g2', 'g3', 'g4'],
    ];

    /** Part 3 questions whose options are amounts (g1 … g4). */
    public const V_AMOUNT_ITEMS = ['3-3', '3-4'];

    public const PART_POINTS = ['1' => 35, '2' => 40, '3' => 25];

    /** @return array<string, list<string>> canonical item => fields (answerable fields only) */
    public static function answerFields(): array
    {
        $out = [];
        foreach (self::P_ITEMS as $i) {
            $out[$i] = self::P_FIELDS;
        }
        foreach (self::F_ITEMS as $i) {
            $out[$i] = \in_array($i, self::F_AMOUNT_ITEMS, true)
                ? [...self::F_FIELDS, self::F_AMOUNT_FIELD]
                : self::F_FIELDS;
        }
        foreach (self::V_ITEMS as $i) {
            $out[$i] = [self::V_FIELD];
        }

        return $out;
    }

    /** @return array<string, list<string>> fields covered by the hash and the PDF (= answer fields) */
    public static function hashFields(): array
    {
        return self::answerFields();
    }

    public static function partOf(string $item): ?string
    {
        if ($item === self::LATE_ITEM || \in_array($item, self::P_ITEMS, true)) {
            return '1';
        }
        if (\in_array($item, self::F_ITEMS, true)) {
            return '2';
        }
        if (\in_array($item, self::V_ITEMS, true)) {
            return '3';
        }

        return null;
    }

    public static function isAnswerField(string $item, string $field): bool
    {
        return \in_array($field, self::answerFields()[$item] ?? [], true);
    }

    public static function isMulti(string $item, string $field): bool
    {
        if ($field === self::F_MULTI_FIELD) {
            return \in_array($item, self::F_ITEMS, true);
        }

        return $field === self::V_FIELD && \in_array($item, self::V_MULTI, true);
    }

    /** @return list<string> fixed value list of an item field (see CODE_VALUES) */
    public static function codeValues(string $item, string $field): array
    {
        if ($field === self::V_FIELD && \in_array($item, self::V_AMOUNT_ITEMS, true)) {
            return self::CODE_VALUES['auswahl_amount'];
        }

        return self::CODE_VALUES[$field] ?? [];
    }
}

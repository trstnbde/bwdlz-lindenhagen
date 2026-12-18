<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Content;

/**
 * Own schema validation for content.<v>.json and key.<v>.json.
 * Returns a list of German error messages; empty list = valid.
 */
final class Validator
{
    /** @var list<string> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $c
     * @return list<string>
     */
    public static function content(array $c, string $variant): array
    {
        $v = new self();
        $v->checkContent($c, $variant);

        return $v->errors;
    }

    /**
     * @param array<string, mixed> $key
     * @param array<string, mixed> $content
     * @return list<string>
     */
    public static function key(array $key, array $content, string $variant): array
    {
        $v = new self();
        $v->checkKey($key, $content, $variant);

        return $v->errors;
    }

    private function err(string $path, string $msg): void
    {
        $this->errors[] = $path . ': ' . $msg;
    }

    private function str(mixed $data, string $path): bool
    {
        if (!\is_string($data) || trim($data) === '') {
            $this->err($path, 'Text fehlt');

            return false;
        }

        return true;
    }

    /** @return array<string, mixed>|null */
    private function obj(mixed $data, string $path): ?array
    {
        if (!\is_array($data) || ($data !== [] && array_is_list($data))) {
            $this->err($path, 'Objekt erwartet');

            return null;
        }

        /** @var array<string, mixed> */
        return $data;
    }

    /** @return list<mixed>|null */
    private function list(mixed $data, string $path): ?array
    {
        if (!\is_array($data) || !array_is_list($data)) {
            $this->err($path, 'Liste erwartet');

            return null;
        }

        return $data;
    }

    /** @return list<string> option values */
    private function options(mixed $data, string $path, ?int $exactCount = null): array
    {
        $list = $this->list($data, $path);
        if ($list === null) {
            return [];
        }
        if ($exactCount !== null && \count($list) !== $exactCount) {
            $this->err($path, 'genau ' . $exactCount . ' Optionen erwartet');
        }
        if (\count($list) < 2) {
            $this->err($path, 'mindestens zwei Optionen erwartet');
        }
        $values = [];
        foreach ($list as $i => $o) {
            $o = $this->obj($o, $path . '[' . $i . ']');
            if ($o === null) {
                continue;
            }
            $val = $o['value'] ?? null;
            if (!\is_string($val) || preg_match('/^[a-z0-9_]{1,40}$/', $val) !== 1) {
                $this->err($path . '[' . $i . '].value', 'Kennung aus a-z, 0-9, _ erwartet');
                continue;
            }
            if (\in_array($val, $values, true)) {
                $this->err($path . '[' . $i . '].value', 'doppelte Kennung ' . $val);
            }
            $this->str($o['label'] ?? null, $path . '[' . $i . '].label');
            $values[] = $val;
        }

        return $values;
    }

    /**
     * @param array<string, mixed>|null $fields
     * @param array<string, list<string>|null> $expected field => required option values (null = any)
     */
    private function fieldGroup(?array $fields, string $path, array $expected): void
    {
        if ($fields === null) {
            return;
        }
        foreach ($expected as $name => $values) {
            $f = $this->obj($fields[$name] ?? null, $path . '.' . $name);
            if ($f === null) {
                continue;
            }
            $this->str($f['label'] ?? null, $path . '.' . $name . '.label');
            $got = $this->options($f['options'] ?? null, $path . '.' . $name . '.options');
            if ($values !== null && $got !== [] && array_diff($values, $got) !== []) {
                $this->err($path . '.' . $name . '.options', 'erwartet: ' . implode(', ', $values));
            }
        }
    }

    /**
     * @param array<string, mixed>|null $msg
     */
    private function message(?array $msg, string $path): void
    {
        if ($msg === null) {
            return;
        }
        foreach (['from', 'subject', 'received', 'body'] as $k) {
            $this->str($msg[$k] ?? null, $path . '.' . $k);
        }
        // optional: weekday of the receipt ("Mo") and attachments
        if (\array_key_exists('weekday', $msg)) {
            $this->str($msg['weekday'], $path . '.weekday');
        }
        if (!\array_key_exists('attachments', $msg)) {
            return;
        }
        foreach ($this->list($msg['attachments'], $path . '.attachments') ?? [] as $i => $a) {
            $ap = $path . '.attachments[' . $i . ']';
            $a = $this->obj($a, $ap);
            if ($a === null) {
                continue;
            }
            $this->str($a['name'] ?? null, $ap . '.name');
            if (isset($a['pages']) && (!\is_int($a['pages']) || $a['pages'] < 1)) {
                $this->err($ap . '.pages', 'positive Ganzzahl erwartet');
            }
            $kinds = array_values(array_filter(['fields', 'pdf', 'text'], static fn (string $k): bool => \array_key_exists($k, $a)));
            if (\count($kinds) !== 1) {
                $this->err($ap, 'genau eines von "fields", "pdf" oder "text" erwartet');
                continue;
            }
            if ($kinds[0] === 'fields') {
                foreach ($this->list($a['fields'], $ap . '.fields') ?? [] as $j => $f) {
                    $f = $this->obj($f, $ap . '.fields[' . $j . ']');
                    if ($f !== null) {
                        $this->str($f['label'] ?? null, $ap . '.fields[' . $j . '].label');
                        $this->str($f['value'] ?? null, $ap . '.fields[' . $j . '].value');
                    }
                }
            } elseif ($kinds[0] === 'pdf') {
                if (!\is_string($a['pdf']) || preg_match('#^/[A-Za-z0-9_./-]+\.pdf$#', $a['pdf']) !== 1 || str_contains($a['pdf'], '..')) {
                    $this->err($ap . '.pdf', 'Pfad zu einer PDF-Datei unter / erwartet');
                }
            } else {
                $this->str($a['text'], $ap . '.text');
            }
        }
    }

    /**
     * @param array<string, mixed> $part
     */
    private function intro(array $part, string $path): void
    {
        $this->str($part['intro'] ?? null, $path . '.intro');
        $ex = $this->obj($part['example'] ?? null, $path . '.example');
        if ($ex !== null) {
            $this->str($ex['hint'] ?? null, $path . '.example.hint');
        }
    }

    /** @param array<string, mixed> $c */
    private function checkContent(array $c, string $variant): void
    {
        if (($c['variant'] ?? null) !== $variant) {
            $this->err('variant', 'muss "' . $variant . '" sein');
        }

        // Teil 1: Postkorb
        $p = $this->obj($c['teil1'] ?? null, 'teil1');
        if ($p !== null) {
            $this->intro($p, 'teil1');
            if (\is_array($p['example'] ?? null)) {
                $this->message($this->obj($p['example']['message'] ?? null, 'teil1.example.message'), 'teil1.example.message');
            }
            $this->str($p['gvp'] ?? null, 'teil1.gvp');
            $msgs = $this->list($p['messages'] ?? null, 'teil1.messages') ?? [];
            $ids = [];
            foreach ($msgs as $i => $m) {
                $m = $this->obj($m, 'teil1.messages[' . $i . ']');
                if ($m === null) {
                    continue;
                }
                $ids[] = $m['id'] ?? null;
                $this->message($m, 'teil1.messages[' . $i . ']');
            }
            if ($ids !== Schema::P_ITEMS) {
                $this->err('teil1.messages', 'Kennungen ' . implode(', ', Schema::P_ITEMS) . ' in dieser Reihenfolge erwartet');
            }
            $late = $this->obj($p['late'] ?? null, 'teil1.late');
            if ($late !== null) {
                if (($late['id'] ?? null) !== Schema::LATE_ITEM) {
                    $this->err('teil1.late.id', 'muss ' . Schema::LATE_ITEM . ' sein');
                }
                $this->message($late, 'teil1.late');
                if (isset($late['target'])) {
                    $this->err('teil1.late.target', 'Das Ziel-Item gehört in den Schlüssel, nicht in den Inhalt');
                }
            }
            $this->fieldGroup($this->obj($p['fields'] ?? null, 'teil1.fields'), 'teil1.fields', [
                'klasse' => ['sofort', 'heute', 'diese_woche', 'ablegen'],
                'zustaendigkeit' => ['sg1', 'sg2', 'sg3', 'keine'],
                'schritt' => ['selbst', 'weiterleiten', 'unterlagen_anfordern', 'termin_verschieben', 'ablegen'],
            ]);
        }

        // Teil 2: Antragsbearbeitung
        $f = $this->obj($c['teil2'] ?? null, 'teil2');
        if ($f !== null) {
            $this->intro($f, 'teil2');
            if (\is_array($f['example'] ?? null)) {
                $this->str($f['example']['title'] ?? null, 'teil2.example.title');
                $docs = $this->obj($f['example']['docs'] ?? null, 'teil2.example.docs');
                if ($docs !== null) {
                    $this->str($docs['antrag'] ?? null, 'teil2.example.docs.antrag');
                }
            }
            $g = $this->obj($f['guideline'] ?? null, 'teil2.guideline');
            if ($g !== null) {
                $this->str($g['title'] ?? null, 'teil2.guideline.title');
                $secs = $this->list($g['sections'] ?? null, 'teil2.guideline.sections') ?? [];
                $nrs = [];
                foreach ($secs as $i => $s) {
                    $s = $this->obj($s, 'teil2.guideline.sections[' . $i . ']');
                    if ($s === null) {
                        continue;
                    }
                    $nrs[] = $s['nr'] ?? null;
                    $this->str($s['title'] ?? null, 'teil2.guideline.sections[' . $i . '].title');
                    $this->str($s['text'] ?? null, 'teil2.guideline.sections[' . $i . '].text');
                }
                if ($nrs !== [1, 2, 3, 4, 5, 6]) {
                    $this->err('teil2.guideline.sections', 'Abschnitte 1 bis 6 erwartet');
                }
            }
            $cases = $this->list($f['cases'] ?? null, 'teil2.cases') ?? [];
            $ids = [];
            foreach ($cases as $i => $case) {
                $path = 'teil2.cases[' . $i . ']';
                $case = $this->obj($case, $path);
                if ($case === null) {
                    continue;
                }
                $id = $case['id'] ?? null;
                $ids[] = $id;
                $this->str($case['title'] ?? null, $path . '.title');
                // optional: the application arrives as an e-mail (sender as a function, time of receipt)
                foreach (['from', 'received'] as $k) {
                    if (\array_key_exists($k, $case)) {
                        $this->str($case[$k], $path . '.' . $k);
                    }
                }
                $docs = $this->obj($case['docs'] ?? null, $path . '.docs');
                if ($docs !== null) {
                    $this->str($docs['antrag'] ?? null, $path . '.docs.antrag');
                    foreach ($docs as $k => $doc) {
                        if (!\in_array($k, ['antrag', 'anlage1', 'anlage2'], true)) {
                            $this->err($path . '.docs.' . $k, 'nur antrag, anlage1, anlage2 zulässig');
                        }
                        $this->str($doc, $path . '.docs.' . $k);
                    }
                }
                if (\in_array($id, Schema::F_AMOUNT_ITEMS, true)) {
                    $a = $this->obj($case['amounts'] ?? null, $path . '.amounts');
                    if ($a !== null) {
                        $this->str($a['label'] ?? null, $path . '.amounts.label');
                        $this->options($a['options'] ?? null, $path . '.amounts.options', 4);
                    }
                } elseif (isset($case['amounts'])) {
                    $this->err($path . '.amounts', 'nur für ' . implode(', ', Schema::F_AMOUNT_ITEMS) . ' zulässig');
                }
            }
            if ($ids !== Schema::F_ITEMS) {
                $this->err('teil2.cases', 'Kennungen ' . implode(', ', Schema::F_ITEMS) . ' in dieser Reihenfolge erwartet');
            }
            $this->fieldGroup($this->obj($f['fields'] ?? null, 'teil2.fields'), 'teil2.fields', [
                'entscheidung' => ['bewilligen', 'ablehnen', 'nachfordern'],
                'nummer' => ['1', '2', '3', '4', '5', '6'],
                'unterlage' => ['antrag', 'anlage1', 'anlage2', 'fehlt'],
            ]);
        }

        // Teil 3: Angebotsvergleich
        $vv = $this->obj($c['teil3'] ?? null, 'teil3');
        if ($vv !== null) {
            $this->intro($vv, 'teil3');
            if (\is_array($vv['example'] ?? null)) {
                $this->str($vv['example']['text'] ?? null, 'teil3.example.text');
                $this->options($vv['example']['options'] ?? null, 'teil3.example.options');
            }
            $this->str($vv['brief'] ?? null, 'teil3.brief');
            $offers = $this->obj($vv['offers'] ?? null, 'teil3.offers');
            if ($offers !== null) {
                $cols = $this->list($offers['columns'] ?? null, 'teil3.offers.columns') ?? [];
                $keys = [];
                foreach ($cols as $i => $col) {
                    $col = $this->obj($col, 'teil3.offers.columns[' . $i . ']');
                    if ($col !== null) {
                        $this->str($col['key'] ?? null, 'teil3.offers.columns[' . $i . '].key');
                        $this->str($col['label'] ?? null, 'teil3.offers.columns[' . $i . '].label');
                        $keys[] = $col['key'] ?? '';
                    }
                }
                $rows = $this->list($offers['rows'] ?? null, 'teil3.offers.rows') ?? [];
                foreach ($rows as $i => $row) {
                    $row = $this->obj($row, 'teil3.offers.rows[' . $i . ']');
                    foreach ($keys as $k) {
                        if ($row !== null && !isset($row[$k])) {
                            $this->err('teil3.offers.rows[' . $i . ']', 'Wert für Spalte ' . (string) $k . ' fehlt');
                        }
                    }
                }
            }
            $qs = $this->list($vv['questions'] ?? null, 'teil3.questions') ?? [];
            $ids = [];
            foreach ($qs as $i => $q) {
                $q = $this->obj($q, 'teil3.questions[' . $i . ']');
                if ($q === null) {
                    continue;
                }
                $id = $q['id'] ?? null;
                $ids[] = $id;
                $type = \in_array($id, Schema::V_MULTI, true) ? 'multi' : 'single';
                if (($q['type'] ?? null) !== $type) {
                    $this->err('teil3.questions[' . $i . '].type', 'muss "' . $type . '" sein');
                }
                $this->str($q['text'] ?? null, 'teil3.questions[' . $i . '].text');
                $this->options($q['options'] ?? null, 'teil3.questions[' . $i . '].options');
            }
            if ($ids !== Schema::V_ITEMS) {
                $this->err('teil3.questions', 'Kennungen ' . implode(', ', Schema::V_ITEMS) . ' in dieser Reihenfolge erwartet');
            }
        }
        if ($this->errors !== []) {
            return;
        }
        // Every option value must have a place in the hand-evaluation code (Schema::CODE_VALUES).
        foreach (Schema::answerFields() as $item => $fields) {
            foreach ($fields as $field) {
                foreach (ContentRepository::options($c, $item, $field) as $o) {
                    if (!\in_array($o['value'], Schema::codeValues($item, $field), true)) {
                        $this->err($item . '.' . $field, 'Option „' . $o['value'] . '“ fehlt in Schema::CODE_VALUES');
                    }
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $key
     * @param array<string, mixed> $content
     */
    private function checkKey(array $key, array $content, string $variant): void
    {
        if (($key['variant'] ?? null) !== $variant) {
            $this->err('variant', 'muss "' . $variant . '" sein');
        }
        $this->str($key['marker'] ?? null, 'marker');
        $total = 0;
        $partTotals = ['1' => 0, '2' => 0, '3' => 0];
        // Late message: 0 points; it only names the target item, whose urgency is
        // scored on the final state by the key of that item.
        $late = $this->obj($key['late'] ?? null, 'late');
        if ($late !== null) {
            if (!in_array($late['target'] ?? null, Schema::P_ITEMS, true)) {
                $this->err('late.target', 'muss eines von ' . implode(', ', Schema::P_ITEMS) . ' sein');
            }
            foreach (array_keys($late) as $k) {
                if ($k !== 'target') {
                    $this->err('late.' . $k, 'nicht mehr zulässig (der Nacheingang bringt keine eigenen Punkte)');
                }
            }
        }
        $items = $this->obj($key['items'] ?? null, 'items');
        if ($items === null) {
            return;
        }
        foreach (Schema::answerFields() as $item => $fields) {
            $it = $this->obj($items[$item] ?? null, 'items.' . $item);
            if ($it === null) {
                continue;
            }
            foreach (array_keys($it) as $f) {
                if (!\in_array($f, $fields, true)) {
                    $this->err('items.' . $item . '.' . $f, 'unbekanntes Feld');
                }
            }
            foreach ($fields as $field) {
                $path = 'items.' . $item . '.' . $field;
                $spec = $this->obj($it[$field] ?? null, $path);
                if ($spec === null) {
                    continue;
                }
                $points = $spec['points'] ?? null;
                if (!\is_int($points) || $points < 1) {
                    $this->err($path . '.points', 'positive Ganzzahl erwartet');
                    continue;
                }
                $total += $points;
                $partTotals[(string) Schema::partOf($item)] += $points;
                $allowed = array_column(ContentRepository::options($content, $item, $field), 'value');
                $correct = $spec['correct'] ?? null;
                $scores = $spec['scores'] ?? null;
                if ($correct === null && $scores === null) {
                    $this->err($path, '"correct" oder "scores" erwartet');
                }
                if ($correct !== null) {
                    $list = $this->list($correct, $path . '.correct') ?? [];
                    if ($list === []) {
                        $this->err($path . '.correct', 'mindestens ein Wert erwartet');
                    }
                    foreach ($list as $val) {
                        if (!\in_array($val, $allowed, true)) {
                            $this->err($path . '.correct', 'unbekannte Option ' . (\is_scalar($val) ? (string) $val : '?'));
                        }
                    }
                }
                if ($scores !== null) {
                    $map = $this->obj($scores, $path . '.scores') ?? [];
                    foreach ($map as $val => $pts) {
                        if (!\in_array((string) $val, $allowed, true)) {
                            $this->err($path . '.scores', 'unbekannte Option ' . $val);
                        }
                        if (!\is_int($pts) || $pts < 0 || $pts > $points) {
                            $this->err($path . '.scores.' . $val, 'Punkte zwischen 0 und ' . $points . ' erwartet');
                        }
                    }
                }
                if ($field === Schema::F_MULTI_FIELD) {
                    // multiple choice scored as "defensible set" (see Scorer::scoreSubset)
                    if (($spec['type'] ?? null) !== 'subset' || $correct === null) {
                        $this->err($path . '.type', 'muss "subset" mit "correct" sein');
                    }
                } elseif (Schema::isMulti($item, $field)) {
                    if (($spec['type'] ?? null) !== 'multi') {
                        $this->err($path . '.type', 'muss "multi" sein');
                    }
                    $oe = $spec['oneError'] ?? null;
                    if (!\is_int($oe) || $oe < 0 || $oe > $points) {
                        $this->err($path . '.oneError', 'Punkte bei genau einem Fehler erwartet');
                    }
                }
            }
        }
        foreach (Schema::PART_POINTS as $part => $expected) {
            if ($partTotals[$part] !== $expected) {
                $this->err('items', 'Teil ' . $part . ' ergibt ' . $partTotals[$part] . ' statt ' . $expected . ' Punkte');
            }
        }
        if ($total !== 100) {
            $this->err('items', 'Summe ' . $total . ' statt 100 Punkte');
        }
    }
}

<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

use App\Content\ContentRepository;
use App\Content\Schema;
use App\Exam\AnswerStore;
use App\Infra\Clock;
use App\Infra\Db;
use App\Scoring\KeyRepository;
use App\Scoring\Scorer;

final class Reports
{
    /** @return list<array<string, mixed>> */
    public static function results(?int $runId = null, ?string $variant = null): array
    {
        $sql = 'SELECT c.code, c.run_id, c.status, c.submit_hash, c.server_hash, c.manual_hash, r.variant, r.is_rehearsal
                FROM candidates c JOIN runs r ON r.id = c.run_id WHERE 1 = 1';
        $params = [];
        if ($runId !== null) {
            $sql .= ' AND c.run_id = ?';
            $params[] = $runId;
        }
        if ($variant !== null) {
            $sql .= ' AND r.variant = ?';
            $params[] = $variant;
        }
        $sql .= ' ORDER BY c.run_id, c.code';
        $res = [];
        foreach (Db::all('SELECT candidate_code, part, points, source FROM results') as $r) {
            $res[(string) $r['candidate_code']][(string) $r['source']][(int) $r['part']] = (int) $r['points'];
        }
        $pdfs = [];
        foreach (Db::all('SELECT candidate_code, COUNT(*) AS n FROM pdfs GROUP BY candidate_code') as $p) {
            $pdfs[(string) $p['candidate_code']] = (int) $p['n'];
        }
        $rows = [];
        foreach (Db::all($sql, $params) as $c) {
            $code = (string) $c['code'];
            $auto = $res[$code]['auto'] ?? null;
            $manual = $res[$code]['manual'] ?? null;
            $use = $auto ?? $manual;
            $source = $auto !== null ? 'auto' : ($manual !== null ? 'manual' : null);
            $check = null;
            if ($auto !== null && $manual !== null) {
                $check = $c['manual_hash'] !== null && $c['manual_hash'] === $c['server_hash'] ? 'match' : 'mismatch';
            }
            $rows[] = [
                'code' => $code,
                'run' => (int) $c['run_id'],
                'rehearsal' => (int) $c['is_rehearsal'] === 1,
                'variant' => (string) $c['variant'],
                'status' => (string) $c['status'],
                'p1' => $use[1] ?? null,
                'p2' => $use[2] ?? null,
                'p3' => $use[3] ?? null,
                'total' => $use === null ? null : array_sum($use),
                'pct1' => self::pct($use[1] ?? null, Schema::PART_POINTS['1']),
                'pct2' => self::pct($use[2] ?? null, Schema::PART_POINTS['2']),
                'pct3' => self::pct($use[3] ?? null, Schema::PART_POINTS['3']),
                'pctTotal' => self::pct($use === null ? null : array_sum($use), array_sum(Schema::PART_POINTS)),
                'source' => $source,
                'manualCheck' => $check,
                'submitCheck' => $c['submit_hash'] === null ? null : ($c['submit_hash'] === $c['server_hash'] ? 'match' : 'mismatch'),
                'pdfs' => $pdfs[$code] ?? 0,
            ];
        }

        return $rows;
    }

    /** Percentage of the maximum, rounded to whole percent. */
    public static function pct(?int $points, int $max): ?int
    {
        return $points === null || $max <= 0 ? null : (int) round(100 * $points / $max);
    }

    /** @param list<array<string, mixed>> $rows */
    public static function csv(array $rows): string
    {
        $out = "\xEF\xBB\xBF";
        $line = static function (array $cells): string {
            return implode(';', array_map(static function ($v): string {
                $s = \is_scalar($v) ? (string) $v : '';
                // Neutralise formula injection in spreadsheet programs.
                if ($s !== '' && \in_array($s[0], ['=', '+', '-', '@'], true) && !is_numeric($s)) {
                    $s = "'" . $s;
                }

                return '"' . str_replace('"', '""', $s) . '"';
            }, $cells)) . "\r\n";
        };
        $out .= $line([
            View::t('col.id'), View::t('col.run'), View::t('col.variant'),
            'Teil 1 %', 'Teil 2 %', 'Teil 3 %', View::t('col.total') . ' %',
            'Teil 1 Punkte', 'Teil 2 Punkte', 'Teil 3 Punkte', View::t('col.total') . ' Punkte',
            View::t('col.source'), View::t('col.status'),
        ]);
        foreach ($rows as $r) {
            $out .= $line([
                $r['code'], $r['run'], $r['variant'], $r['pct1'], $r['pct2'], $r['pct3'], $r['pctTotal'],
                $r['p1'], $r['p2'], $r['p3'], $r['total'],
                $r['source'] === null ? '' : View::t('source.' . $r['source']), View::t('cstatus.' . $r['status']),
            ]);
        }

        return $out;
    }

    /**
     * Item analysis per variant: solution rate per item field and choice frequency per option.
     *
     * @return array<string, mixed>
     */
    public static function itemAnalysis(string $variant): array
    {
        $contentRepo = new ContentRepository();
        $content = $contentRepo->load($variant);
        $key = (new KeyRepository($contentRepo))->load($variant);
        $max = Scorer::maxPoints($key);
        // Finished online and hand-evaluated IDs; a hand evaluation takes precedence when present.
        $rows = Db::all("SELECT c.code, c.status, EXISTS (SELECT 1 FROM manual_answers m WHERE m.candidate_code = c.code) AS has_manual
                         FROM candidates c JOIN runs r ON r.id = c.run_id
                         WHERE r.variant = ? AND r.is_rehearsal = 0
                           AND (c.status = 'abgeschlossen' OR EXISTS (SELECT 1 FROM manual_answers m2 WHERE m2.candidate_code = c.code))
                         ORDER BY c.code", [$variant]);
        $codes = [];
        $manual = [];
        foreach ($rows as $r) {
            $codes[] = (string) $r['code'];
            $manual[(string) $r['code']] = (int) $r['has_manual'] === 1;
        }
        $nManual = \count(array_filter($manual));
        $stats = [];
        $all = Schema::answerFields();
        foreach ($all as $item => $fields) {
            foreach ($fields as $f) {
                $opts = [];
                foreach (ContentRepository::options($content, $item, $f) as $o) {
                    $opts[$o['value']] = ['label' => $o['label'], 'count' => 0];
                }
                $stats[$item][$f] = ['n' => 0, 'full' => 0, 'points' => 0, 'max' => $max[$item][$f], 'empty' => 0, 'options' => $opts];
            }
        }
        foreach ($codes as $code) {
            $answers = $manual[$code] ? AnswerStore::manual($code) : AnswerStore::answers($code);
            $score = Scorer::score($key, $answers);
            foreach ($all as $item => $fields) {
                foreach ($fields as $f) {
                    $s = &$stats[$item][$f];
                    $s['n']++;
                    $pts = $score['fields'][$item][$f];
                    $s['points'] += $pts;
                    if ($pts === $s['max']) {
                        $s['full']++;
                    }
                    $v = $answers[$item][$f] ?? null;
                    $vals = \is_array($v) ? $v : ($v === null ? [] : [$v]);
                    if ($vals === []) {
                        $s['empty']++;
                    }
                    foreach ($vals as $x) {
                        if (\is_string($x) && isset($s['options'][$x])) {
                            $s['options'][$x]['count']++;
                        }
                    }
                    unset($s);
                }
            }
        }

        return ['variant' => $variant, 'n' => \count($codes), 'nOnline' => \count($codes) - $nManual, 'nManual' => $nManual, 'stats' => $stats, 'content' => $content, 'generated' => Clock::local(Clock::now(), 'd.m.Y H:i')];
    }
}

<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Exam;

use App\Content\ContentException;
use App\Content\ContentRepository;
use App\Content\Schema;
use App\Domain\AnswerHash;
use App\Infra\Clock;
use App\Infra\Db;
use App\Infra\Logger;
use App\Scoring\KeyRepository;
use App\Scoring\Scorer;

/**
 * Reads answers and (re)computes results.
 */
final class AnswerStore
{
    /** @return array<string, array<string, mixed>> item => field => value */
    public static function answers(string $code, string $table = 'answers'): array
    {
        $table = $table === 'manual_answers' ? 'manual_answers' : 'answers';
        $out = [];
        foreach (Db::all('SELECT item, field, value FROM ' . $table . ' WHERE candidate_code = ?', [$code]) as $r) {
            $out[(string) $r['item']][(string) $r['field']] = self::decode($r['value']);
        }

        return $out;
    }

    public static function decode(mixed $raw): mixed
    {
        if (!\is_string($raw) || $raw === '') {
            return null;
        }
        try {
            return json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    public static function encode(mixed $v): ?string
    {
        $n = AnswerHash::normalize($v);

        return $n === null ? null : (string) json_encode($n, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param array<string, array<string, mixed>> $answers */
    public static function hash(array $answers): string
    {
        return AnswerHash::hash(Schema::hashFields(), $answers);
    }

    /** @return array<string, array<string, mixed>> */
    public static function manual(string $code): array
    {
        return self::answers($code, 'manual_answers');
    }

    /**
     * Recomputes the results of a candidate for both sources.
     *
     * @throws ContentException
     */
    public static function recompute(string $code): void
    {
        $row = Db::one('SELECT c.code, r.variant FROM candidates c JOIN runs r ON r.id = c.run_id WHERE c.code = ?', [$code]);
        if ($row === null) {
            return;
        }
        $keys = new KeyRepository(new ContentRepository());
        $key = $keys->load((string) $row['variant']);
        $now = Clock::toDb(Clock::now());

        $hasAuto = (int) Db::value('SELECT COUNT(*) FROM answers WHERE candidate_code = ?', [$code]) > 0
            || (int) Db::value('SELECT COUNT(*) FROM parts WHERE candidate_code = ?', [$code]) > 0;
        Db::exec("DELETE FROM results WHERE candidate_code = ? AND source = 'auto'", [$code]);
        if ($hasAuto) {
            $answers = self::answers($code);
            $score = Scorer::score($key, $answers);
            foreach ($score['parts'] as $part => $pts) {
                Db::exec("INSERT INTO results (candidate_code, part, points, source, computed_at) VALUES (?, ?, ?, 'auto', ?)", [$code, $part, $pts, $now]);
            }
            Db::exec('UPDATE candidates SET server_hash = ? WHERE code = ?', [self::hash($answers), $code]);
        }

        Db::exec("DELETE FROM results WHERE candidate_code = ? AND source = 'manual'", [$code]);
        if ((int) Db::value('SELECT COUNT(*) FROM manual_answers WHERE candidate_code = ?', [$code]) > 0) {
            $manual = self::manual($code);
            $score = Scorer::score($key, $manual);
            foreach ($score['parts'] as $part => $pts) {
                Db::exec("INSERT INTO results (candidate_code, part, points, source, computed_at) VALUES (?, ?, ?, 'manual', ?)", [$code, $part, $pts, $now]);
            }
            Db::exec('UPDATE candidates SET manual_hash = ? WHERE code = ?', [self::hash($manual), $code]);
        }
        Logger::info('results recomputed', ['candidate' => $code]);
    }
}

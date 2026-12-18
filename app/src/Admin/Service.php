<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

use App\Content\Schema;
use App\Domain\IdCheck;
use App\Domain\TimeWindow;
use App\Domain\Variant;
use App\Infra\Clock;
use App\Infra\Config;
use App\Infra\Db;

/**
 * Admin operations shared by the web backend and the CLI scripts.
 */
final class Service
{
    public const USERNAME_PATTERN = '/^[A-Za-z0-9._-]{3,64}$/';

    /**
     * @throws \InvalidArgumentException on invalid input
     * @throws \DomainException if the user name exists
     */
    public static function createUser(string $username, string $password, string $role): int
    {
        if (preg_match(self::USERNAME_PATTERN, $username) !== 1 || mb_strlen($password) < 12 || !\in_array($role, Auth::ROLES, true)) {
            throw new \InvalidArgumentException('invalid user data');
        }
        if (Db::one('SELECT id FROM admin_users WHERE username = ?', [$username]) !== null) {
            throw new \DomainException('user exists');
        }
        Db::exec(
            'INSERT INTO admin_users (username, password_hash, role, created_at) VALUES (?, ?, ?, ?)',
            [$username, Auth::hashPassword($password), $role, Clock::toDb(Clock::now())],
        );

        return (int) Db::pdo()->lastInsertId();
    }

    /** @return list<string> */
    public static function usedCodes(): array
    {
        return array_map(static fn (array $r): string => (string) $r['code'], Db::all('SELECT code FROM candidates'));
    }

    /**
     * Draws IDs for the given runs (only runs that have fewer than $perRun IDs).
     *
     * @param list<int> $runIds
     * @return array<int, list<string>> run => new codes
     */
    public static function drawIds(array $runIds, int $perRun): array
    {
        return Db::tx(static function () use ($runIds, $perRun): array {
            $out = [];
            foreach ($runIds as $runId) {
                if (Db::one('SELECT id FROM runs WHERE id = ?', [$runId]) === null) {
                    throw new \InvalidArgumentException('Unknown run ' . $runId);
                }
                $have = (int) Db::value('SELECT COUNT(*) FROM candidates WHERE run_id = ?', [$runId]);
                $need = max(0, $perRun - $have);
                $codes = IdCheck::draw($need, self::usedCodes());
                foreach ($codes as $code) {
                    Db::exec('INSERT INTO candidates (code, run_id) VALUES (?, ?)', [$code, $runId]);
                }
                $out[$runId] = $codes;
            }

            return $out;
        });
    }

    /** Creates a shortened rehearsal run for today with fresh IDs. Returns the run id. */
    public static function createRehearsal(string $variant, float $scale, int $count): int
    {
        Variant::assert($variant);
        $scale = max(0.01, min(1.0, $scale));
        $id = (int) Db::value('SELECT COALESCE(MAX(id), 89) + 1 FROM runs WHERE id >= 90');
        if ($id > 250) {
            throw new \RangeException('Too many rehearsal runs');
        }
        $now = Clock::now();
        Db::exec(
            "INSERT INTO runs (id, date, starts_at, variant, status, time_scale, is_rehearsal) VALUES (?, ?, ?, ?, 'geplant', ?, 1)",
            [$id, Clock::local($now, 'Y-m-d'), Clock::toDb($now), $variant, $scale],
        );
        if ($count > 0) {
            self::drawIds([$id], $count);
        }

        return $id;
    }

    /** @return list<int> ids of the regular (non-rehearsal) runs */
    public static function regularRunIds(): array
    {
        return array_map(static fn (array $r): int => (int) $r['id'], Db::all('SELECT id FROM runs WHERE is_rehearsal = 0 ORDER BY starts_at, id'));
    }

    /** Adds a regular run (ids 1–89; rehearsal runs use 90+). Returns the new id. */
    public static function createRun(string $date, string $time, string $variant): int
    {
        Variant::assert($variant);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || preg_match('/^\d{2}:\d{2}$/', $time) !== 1) {
            throw new \InvalidArgumentException('invalid date or time');
        }
        $used = array_map('intval', array_column(Db::all('SELECT id FROM runs WHERE id < 90'), 'id'));
        $id = 1;
        while (\in_array($id, $used, true)) {
            $id++;
        }
        if ($id >= 90) {
            throw new \RangeException('Too many runs');
        }
        $local = new \DateTimeImmutable($date . ' ' . $time, Config::timezone());
        Db::exec("INSERT INTO runs (id, date, starts_at, variant, status) VALUES (?, ?, ?, ?, 'geplant')", [$id, $date, Clock::toDb($local), $variant]);

        return $id;
    }

    /**
     * Deletes a run. A regular run can only be deleted while none of its IDs has started
     * the exercise; its unused IDs are deleted with it. Rehearsal runs are deleted with all data.
     *
     * @throws \DomainException if participants of a regular run have already started
     * @throws \InvalidArgumentException if the run does not exist
     */
    public static function deleteRun(int $runId): void
    {
        $run = Db::one('SELECT id, is_rehearsal, status FROM runs WHERE id = ?', [$runId]);
        if ($run === null) {
            throw new \InvalidArgumentException('Unknown run');
        }
        if ((int) $run['is_rehearsal'] === 0) {
            $started = (int) Db::value('SELECT COUNT(*) FROM parts p JOIN candidates c ON c.code = p.candidate_code WHERE c.run_id = ?', [$runId]);
            if ($started > 0 || $run['status'] === 'laeuft') {
                throw new \DomainException('run has started participants');
            }
        }
        foreach (Db::all('SELECT p.path FROM pdfs p JOIN candidates c ON c.code = p.candidate_code WHERE c.run_id = ?', [$runId]) as $p) {
            @unlink(Config::storageDir() . '/' . $p['path']);
        }
        Db::exec('DELETE FROM candidates WHERE run_id = ?', [$runId]);
        Db::exec('DELETE FROM runs WHERE id = ?', [$runId]);
    }


    public static function setRunStatus(int $runId, string $status): void
    {
        $now = Clock::toDb(Clock::now());
        match ($status) {
            'freigeschaltet' => Db::exec("UPDATE runs SET status = 'freigeschaltet', started_at = NULL, ended_at = NULL WHERE id = ?", [$runId]),
            'laeuft' => Db::exec("UPDATE runs SET status = 'laeuft', started_at = COALESCE(started_at, ?) WHERE id = ?", [$now, $runId]),
            'beendet' => Db::exec("UPDATE runs SET status = 'beendet', ended_at = ? WHERE id = ?", [$now, $runId]),
            'geplant' => Db::exec("UPDATE runs SET status = 'geplant', started_at = NULL, ended_at = NULL WHERE id = ?", [$runId]),
            default => throw new \InvalidArgumentException('Unknown status'),
        };
        if ($status === 'beendet') {
            // Tokens expire one hour after the end of the run.
            Db::exec(
                'UPDATE tokens SET expires_at = LEAST(expires_at, ?) WHERE run_id = ?',
                [Clock::toDb(Clock::now()->modify('+1 hour')), $runId],
            );
        }
    }

    public static function resetSeat(string $code): void
    {
        Db::exec('DELETE FROM tokens WHERE candidate_code = ?', [$code]);
        Db::exec("UPDATE candidates SET status = IF(status = 'ausgegeben', 'ausgegeben', status) WHERE code = ?", [$code]);
    }

    /** Deletes all participant data (keeps runs, admin users and the audit log). */
    public static function deleteAllParticipantData(): int
    {
        foreach (Db::all('SELECT path FROM pdfs') as $p) {
            @unlink(Config::storageDir() . '/' . $p['path']);
        }
        $n = (int) Db::value('SELECT COUNT(*) FROM candidates');
        Db::exec('DELETE FROM candidates');
        Db::exec('DELETE FROM runs WHERE is_rehearsal = 1');
        Db::exec("UPDATE runs SET status = 'geplant', started_at = NULL, ended_at = NULL");
        Db::exec('DELETE FROM rate_limits');

        return $n;
    }

    /** SQL dump of the participant tables, generated in PHP (works without mysqldump). */
    public static function backupSql(): string
    {
        $tables = ['runs', 'candidates', 'parts', 'answers', 'snapshots', 'manual_answers', 'results', 'pdfs', 'audit_log'];
        $pdo = Db::pdo();
        $out = "-- VFA backup " . gmdate('Y-m-d\TH:i:s\Z') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n";
        foreach ($tables as $table) {
            $out .= "\n-- {$table}\nDELETE FROM `{$table}`;\n";
            foreach (Db::all('SELECT * FROM `' . $table . '`') as $row) {
                $vals = array_map(static fn ($v): string => $v === null ? 'NULL' : (string) $pdo->quote((string) $v), array_values($row));
                $out .= 'INSERT INTO `' . $table . '` (`' . implode('`, `', array_keys($row)) . '`) VALUES (' . implode(', ', $vals) . ");\n";
            }
        }

        return $out . "SET FOREIGN_KEY_CHECKS = 1;\n";
    }

    /**
     * Live status of one run.
     *
     * @return array<string, mixed>
     */
    public static function live(int $runId): array
    {
        $run = Db::one('SELECT * FROM runs WHERE id = ?', [$runId]);
        if ($run === null) {
            return ['run' => null, 'candidates' => []];
        }
        $now = Clock::now();
        $nowMs = Clock::toMs($now);
        $parts = [];
        foreach (Db::all('SELECT p.* FROM parts p JOIN candidates c ON c.code = p.candidate_code WHERE c.run_id = ?', [$runId]) as $p) {
            $parts[(string) $p['candidate_code']][(int) $p['part']] = $p;
        }
        $counts = [];
        foreach (Db::all('SELECT a.candidate_code, COUNT(*) AS n FROM answers a JOIN candidates c ON c.code = a.candidate_code
                          WHERE c.run_id = ? AND a.value IS NOT NULL GROUP BY a.candidate_code', [$runId]) as $r) {
            $counts[(string) $r['candidate_code']] = (int) $r['n'];
        }
        $tokens = [];
        foreach (Db::all('SELECT t.candidate_code FROM tokens t WHERE t.run_id = ? AND t.expires_at > ?', [$runId, Clock::toDb($now)]) as $r) {
            $tokens[(string) $r['candidate_code']] = true;
        }
        $list = [];
        $answerFieldCount = array_sum(array_map('count', Schema::answerFields()));
        foreach (Db::all('SELECT * FROM candidates WHERE run_id = ? ORDER BY code', [$runId]) as $c) {
            $code = (string) $c['code'];
            $current = null;
            $remaining = null;
            foreach (TimeWindow::PARTS as $p) {
                if (isset($parts[$code][(int) $p])) {
                    $current = $p;
                    $end = Clock::parseDb($parts[$code][(int) $p]['ends_at']);
                    $remaining = $end === null ? null : (int) max(0, intdiv(Clock::toMs($end) - $nowMs, 1000));
                }
            }
            $lastSeen = Clock::parseDb($c['last_seen']);
            $lastSync = Clock::parseDb($c['last_sync']);
            $list[] = [
                'code' => $code,
                'status' => $c['status'],
                'locked' => (int) $c['locked'] === 1,
                'seat' => isset($tokens[$code]),
                'ext' => (int) $c['time_ext_pct'],
                'part' => $c['status'] === 'abgeschlossen' ? 'Abschluss' : ($current ?? $c['current_part']),
                'remaining' => $c['status'] === 'abgeschlossen' ? null : $remaining,
                'answered' => (int) round(100 * ($counts[$code] ?? 0) / max(1, $answerFieldCount)),
                'lastSeenAgo' => $lastSeen === null ? null : intdiv($nowMs - Clock::toMs($lastSeen), 1000),
                'lastSeen' => Clock::local($lastSeen, 'H:i:s'),
                'lastSync' => Clock::local($lastSync, 'H:i:s'),
            ];
        }

        return [
            'run' => [
                'id' => (int) $run['id'],
                'status' => $run['status'],
                'variant' => $run['variant'],
                'startedAt' => Clock::local(Clock::parseDb($run['started_at']), 'H:i:s'),
            ],
            'serverTime' => Clock::local($now, 'H:i:s'),
            'candidates' => $list,
        ];
    }
}

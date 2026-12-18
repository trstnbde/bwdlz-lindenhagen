<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Exam;

use App\Content\ContentException;
use App\Content\ContentRepository;
use App\Content\Schema;
use App\Domain\IdCheck;
use App\Domain\SeededShuffle;
use App\Domain\TimeWindow;
use App\Http\Middleware;
use App\Http\Request;
use App\Http\Response;
use App\Infra\Clock;
use App\Infra\Config;
use App\Infra\Db;
use App\Infra\Logger;

/**
 * Participant API (/api/*). Never returns keys or points.
 */
final class ExamApi
{
    /** Login is possible only while the run is running (one step "Lauf starten"). */
    private const ACTIVE_RUN = ['laeuft'];
    public const MAX_PDF_BYTES = 2 * 1024 * 1024;

    public function __construct(private ContentRepository $content = new ContentRepository())
    {
    }

    private static function ms(?\DateTimeImmutable $d): ?int
    {
        return $d === null ? null : Clock::toMs($d);
    }

    // ---------------------------------------------------------------- auth

    /** @return array<string, mixed>|Response */
    private function auth(Request $req): array|Response
    {
        if (!Middleware::examIpAllowed($req)) {
            return Response::error('forbidden', 'Zugriff nicht erlaubt', 403);
        }
        $token = $req->bearer();
        if ($token === null) {
            return Response::error('unauthorized', 'Anmeldung erforderlich', 401);
        }
        $row = Db::one(
            'SELECT t.candidate_code, t.expires_at, c.time_ext_pct, c.status AS cstatus, c.locked,
                    r.id AS run_id, r.date, r.starts_at, r.variant, r.status AS rstatus, r.started_at AS run_started,
                    r.ended_at, r.time_scale, r.is_rehearsal
             FROM tokens t JOIN candidates c ON c.code = t.candidate_code JOIN runs r ON r.id = t.run_id
             WHERE t.hash = ? AND c.run_id = t.run_id',
            [hash('sha256', $token)],
        );
        $now = Clock::now();
        if ($row === null || Clock::parseDb($row['expires_at']) < $now || (int) $row['locked'] === 1) {
            return Response::error('unauthorized', 'Sitzung abgelaufen. Bitte wenden Sie sich an die Aufsicht.', 401);
        }
        $ended = Clock::parseDb($row['ended_at']);
        if ($row['rstatus'] === 'geplant' || ($row['rstatus'] === 'beendet' && $ended !== null && $ended->modify('+1 hour') < $now)) {
            return Response::error('unauthorized', 'Der Lauf ist nicht gestartet.', 401);
        }
        Db::exec('UPDATE candidates SET last_seen = ? WHERE code = ?', [Clock::toDb($now), $row['candidate_code']]);
        return $row;
    }

    /** @param array<string, mixed> $ctx */
    private static function scale(array $ctx): float
    {
        return (float) $ctx['time_scale'];
    }

    /**
     * @param array<string, mixed> $ctx
     * @return array<string, array<string, int|null>>
     */
    private static function partsOf(array $ctx): array
    {
        $out = [];
        foreach (Db::all('SELECT part, started_at, ends_at, late_at FROM parts WHERE candidate_code = ?', [$ctx['candidate_code']]) as $p) {
            $out[(string) $p['part']] = [
                'startedAt' => self::ms(Clock::parseDb($p['started_at'])),
                'endsAt' => self::ms(Clock::parseDb($p['ends_at'])),
                'lateAt' => self::ms(Clock::parseDb($p['late_at'])),
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $ctx
     * @return array<string, mixed>
     */
    private static function sessionInfo(array $ctx): array
    {
        $ext = (int) $ctx['time_ext_pct'];
        $scale = self::scale($ctx);
        $windows = [];
        foreach (TimeWindow::PARTS as $p) {
            $windows[$p] = TimeWindow::duration($p, $ext, $scale);
        }
        $startsAt = Clock::parseDb($ctx['starts_at']);

        return [
            'code' => $ctx['candidate_code'],
            'run' => [
                'id' => (int) $ctx['run_id'],
                'date' => Clock::local($startsAt, 'd.m.Y'),
                'isoDate' => Clock::local($startsAt, 'Y-m-d'),
                'time' => Clock::local($startsAt, 'H:i'),
                'rehearsal' => (int) $ctx['is_rehearsal'] === 1,
            ],
            'variant' => $ctx['variant'],
            'windows' => $windows,
            'lateOffset' => TimeWindow::lateMessageOffset($ext, $scale),
            'interstitial' => TimeWindow::INTERSTITIAL_SECONDS,
            'grace' => TimeWindow::GRACE_SECONDS,
            'warnAt' => TimeWindow::WARN_SECONDS,
            'seed' => SeededShuffle::seedFor((string) $ctx['candidate_code'], (string) $ctx['variant'], Config::string('SEED_SECRET', 'dev-secret')),
            'serverTime' => Clock::nowMs(),
        ];
    }

    // ------------------------------------------------------------ endpoints

    public function time(Request $req): Response
    {
        return Response::json(['serverTime' => Clock::nowMs()]);
    }

    /**
     * Public content of all variants for the offline emergency mode (ID 999).
     * No participant token (the app may be offline later), but behind the Basic Auth
     * of the whole app and the optional exam-room IP list. Never contains keys.
     */
    public function offlineContent(Request $req): Response
    {
        if (!Middleware::examIpAllowed($req)) {
            return Response::error('forbidden', 'Zugriff nicht erlaubt', 403);
        }
        if (!Middleware::rateLimit('offline|' . $req->ip, 60, 60)) {
            return Response::error('rate_limited', 'Zu viele Anfragen.', 429);
        }
        $out = [];
        foreach (\App\Domain\Variant::ALL as $v) {
            try {
                $out[$v] = $this->content->load($v);
            } catch (ContentException $e) {
                Logger::error('offline content invalid', ['file' => $e->fileName]);
            }
        }

        $runs = [];
        foreach (Db::all('SELECT id, starts_at FROM runs WHERE is_rehearsal = 0 ORDER BY starts_at, id') as $r) {
            $start = Clock::parseDb($r['starts_at']);
            $runs[] = ['id' => (int) $r['id'], 'date' => Clock::local($start, 'd.m.Y'), 'time' => Clock::local($start, 'H:i')];
        }

        return Response::json([
            'variants' => $out,
            'windows' => TimeWindow::BASE,
            'warnAt' => TimeWindow::WARN_SECONDS,
            'runs' => $runs,
            'serverTime' => Clock::nowMs(),
        ]);
    }

    /** Public links for the footer (terms of use, privacy policy, imprint). */
    public function legal(Request $req): Response
    {
        return Response::json(\App\Admin\Settings::legalLinks());
    }

    public function session(Request $req): Response
    {
        if (!Middleware::examIpAllowed($req)) {
            return Response::error('forbidden', 'Zugriff nicht erlaubt', 403);
        }
        if (!Middleware::rateLimit('session|' . $req->ip, 30, 60)) {
            return Response::error('rate_limited', 'Zu viele Versuche. Bitte warten Sie eine Minute.', 429);
        }
        $body = $req->json();
        $id = \is_array($body) && \is_string($body['id'] ?? null) ? $body['id'] : '';
        if (!IdCheck::isIssuable($id)) {
            return Response::error('invalid_id', 'Bitte prüfen Sie Ihre ID.', 422);
        }
        $row = Db::one(
            'SELECT c.code, c.status, c.locked, c.run_id, r.status AS rstatus
             FROM candidates c LEFT JOIN runs r ON r.id = c.run_id WHERE c.code = ?',
            [$id],
        );
        if ($row === null || $row['run_id'] === null) {
            return Response::error('unknown_id', 'Diese ID ist nicht freigegeben. Bitte prüfen Sie Ihre ID.', 403);
        }
        if ((int) $row['locked'] === 1) {
            return Response::error('locked', 'Diese ID ist gesperrt. Bitte wenden Sie sich an die Aufsicht.', 403);
        }
        if (!\in_array($row['rstatus'], self::ACTIVE_RUN, true)) {
            return Response::error('run_closed', 'Ihr Lauf ist noch nicht gestartet. Bitte warten Sie auf die Aufsicht.', 403);
        }
        if ($row['status'] === 'abgeschlossen') {
            return Response::error('finished', 'Diese ID hat die Übung bereits abgeschlossen.', 403);
        }
        $now = Clock::now();
        $active = (int) Db::value('SELECT COUNT(*) FROM tokens WHERE candidate_code = ? AND expires_at > ?', [$id, Clock::toDb($now)]);
        if ($active > 0) {
            return Response::error('in_use', 'Diese ID ist bereits an einem Platz angemeldet. Bitte wenden Sie sich an die Aufsicht.', 409);
        }
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        Db::exec(
            'INSERT INTO tokens (hash, candidate_code, run_id, expires_at, created_at) VALUES (?, ?, ?, ?, ?)',
            [hash('sha256', $token), $id, $row['run_id'], Clock::toDb($now->add(new \DateInterval('PT8H'))), Clock::toDb($now)],
        );
        if ($row['status'] === 'ausgegeben') {
            Db::exec("UPDATE candidates SET status = 'angemeldet' WHERE code = ?", [$id]);
        }
        Logger::info('participant login', ['candidate' => $id, 'run' => (int) $row['run_id']]);
        $ctx = $this->auth(new Request('GET', '/', ['x-exam-token' => $token], ip: $req->ip));
        if ($ctx instanceof Response) {
            return $ctx;
        }

        return Response::json(['token' => $token] + self::sessionInfo($ctx) + ['parts' => self::partsOf($ctx)]);
    }

    public function content(Request $req): Response
    {
        $ctx = $this->auth($req);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        try {
            return Response::json($this->content->load((string) $ctx['variant']));
        } catch (ContentException $e) {
            Logger::error('content invalid', ['file' => $e->fileName]);

            return Response::error('content_error', 'Die Inhalte sind nicht verfügbar. Bitte wenden Sie sich an die Aufsicht.', 503);
        }
    }

    /** Lightweight status, also used as heartbeat. */
    public function runStatus(Request $req): Response
    {
        $ctx = $this->auth($req);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $queue = (int) ($req->query['q'] ?? 0);
        $part = \is_string($req->query['p'] ?? null) ? substr((string) $req->query['p'], 0, 16) : null;
        Db::exec(
            'UPDATE candidates SET queue_length = ?, current_part = COALESCE(?, current_part) WHERE code = ?',
            [max(0, min(9999, $queue)), $part !== null && preg_match('/^[A-Za-z0-9_]{1,16}$/', $part) === 1 ? $part : null, $ctx['candidate_code']],
        );

        return Response::json([
            'status' => $ctx['rstatus'],
            'startedAt' => self::ms(Clock::parseDb($ctx['run_started'])),
            'serverTime' => Clock::nowMs(),
        ]);
    }

    /** Full state for reloads and seat changes. */
    public function state(Request $req): Response
    {
        $ctx = $this->auth($req);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $answers = [];
        foreach (Db::all('SELECT item, field, value, client_ts FROM answers WHERE candidate_code = ?', [$ctx['candidate_code']]) as $a) {
            $answers[] = [
                'item' => $a['item'],
                'field' => $a['field'],
                'value' => AnswerStore::decode($a['value']),
                'clientTs' => self::ms(Clock::parseDb($a['client_ts'])),
            ];
        }

        return Response::json(self::sessionInfo($ctx) + [
            'status' => $ctx['rstatus'],
            'candidateStatus' => $ctx['cstatus'],
            'parts' => self::partsOf($ctx),
            'answers' => $answers,
        ]);
    }

    public function startPart(Request $req): Response
    {
        $ctx = $this->auth($req);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $part = $req->param('part');
        if (!TimeWindow::isPart($part)) {
            return Response::error('bad_part', 'Unbekannter Teil', 404);
        }
        if ($ctx['rstatus'] !== 'laeuft') {
            return Response::error('run_not_started', 'Der Lauf wurde noch nicht gestartet.', 409);
        }
        $code = (string) $ctx['candidate_code'];
        $existing = self::partsOf($ctx);
        if (isset($existing[$part])) {
            return Response::json($existing[$part] + ['part' => $part, 'serverTime' => Clock::nowMs()]);
        }
        $now = Clock::now();
        $earliest = Clock::parseDb($ctx['run_started']) ?? $now;
        $prev = TimeWindow::previous($part);
        if ($prev !== null) {
            if (!isset($existing[$prev])) {
                return Response::error('order', 'Die Teile werden nacheinander bearbeitet.', 409);
            }
            $prevEnd = Clock::fromMs((int) $existing[$prev]['endsAt']);
            if ($now < $prevEnd->modify('-2 seconds')) {
                return Response::error('too_early', 'Der vorherige Teil läuft noch.', 409);
            }
            $earliest = $prevEnd;
        }
        // An offline client may report the moment it actually started (bounded).
        $startedAt = $now;
        $body = $req->json();
        if (\is_array($body) && \is_int($body['clientTs'] ?? null)) {
            $client = Clock::fromMs($body['clientTs']);
            if ($client < $now && $client >= $earliest && $client >= $now->modify('-15 minutes')) {
                $startedAt = $client;
            }
        }
        $ext = (int) $ctx['time_ext_pct'];
        $scale = self::scale($ctx);
        $endsAt = TimeWindow::endsAt($startedAt, $part, $ext, $scale);
        $lateAt = $part === '1' ? $startedAt->add(new \DateInterval('PT' . TimeWindow::lateMessageOffset($ext, $scale) . 'S')) : null;
        Db::exec(
            'INSERT IGNORE INTO parts (candidate_code, part, started_at, ends_at, late_at) VALUES (?, ?, ?, ?, ?)',
            [$code, $part, Clock::toDb($startedAt), Clock::toDb($endsAt), $lateAt === null ? null : Clock::toDb($lateAt)],
        );
        Db::exec("UPDATE candidates SET status = 'in_bearbeitung', current_part = ? WHERE code = ? AND status <> 'abgeschlossen'", [$part, $code]);
        $parts = self::partsOf($ctx);

        return Response::json($parts[$part] + ['part' => $part, 'serverTime' => Clock::nowMs()]);
    }

    /** The participant finishes a part early (all answered); the next part may start. */
    public function finishPart(Request $req): Response
    {
        $ctx = $this->auth($req);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $part = $req->param('part');
        if (!TimeWindow::isPart($part)) {
            return Response::error('bad_part', 'Unbekannter Teil', 404);
        }
        $code = (string) $ctx['candidate_code'];
        $row = Db::one('SELECT started_at, ends_at, late_at, submitted_at FROM parts WHERE candidate_code = ? AND part = ?', [$code, $part]);
        if ($row === null) {
            return Response::error('order', 'Der Teil wurde noch nicht begonnen.', 409);
        }
        $started = Clock::parseDb($row['started_at']);
        $ends = Clock::parseDb($row['ends_at']);
        if ($started === null || $ends === null) {
            return Response::error('order', 'Der Teil wurde noch nicht begonnen.', 409);
        }
        $now = Clock::now();
        if ($now >= $ends) {
            // already over (finished early before, or the time ran out): idempotent
            return Response::json(self::partsOf($ctx)[$part] + ['part' => $part, 'serverTime' => Clock::nowMs()]);
        }
        $body = $req->json();
        $client = \is_array($body) && \is_int($body['clientTs'] ?? null) ? Clock::fromMs($body['clientTs']) : null;
        $end = TimeWindow::earlyEnd($started, $ends, Clock::parseDb($row['late_at']), $client, $now);
        if ($end === null) {
            return Response::error('too_early', 'Der Teil kann noch nicht abgeschlossen werden.', 409);
        }
        // completeness is enforced by the client; only log deviations here
        $given = [];
        foreach (Db::all('SELECT item, field, value FROM answers WHERE candidate_code = ?', [$code]) as $a) {
            $v = AnswerStore::decode($a['value']);
            if ($v !== null && $v !== '' && $v !== []) {
                $given[$a['item'] . '.' . $a['field']] = true;
            }
        }
        $total = 0;
        $answered = 0;
        foreach (Schema::answerFields() as $item => $itemFields) {
            if (Schema::partOf((string) $item) !== $part) {
                continue;
            }
            foreach ($itemFields as $f) {
                ++$total;
                $answered += isset($given[$item . '.' . $f]) ? 1 : 0;
            }
        }
        if ($answered < $total) {
            Logger::info('part finished early with open fields', ['candidate' => $code, 'part' => $part, 'answered' => $answered, 'fields' => $total]);
        }
        Db::exec('UPDATE parts SET ends_at = ?, submitted_at = COALESCE(submitted_at, ?) WHERE candidate_code = ? AND part = ?', [Clock::toDb($end), Clock::toDb($now), $code, $part]);
        Logger::info('part finished early', ['candidate' => $code, 'part' => $part, 'savedMs' => Clock::toMs($ends) - Clock::toMs($end)]);

        return Response::json(self::partsOf($ctx)[$part] + ['part' => $part, 'serverTime' => Clock::nowMs()]);
    }

    /**
     * Validates one answer value against the public content.
     *
     * @param array<string, mixed> $content
     */
    private static function validValue(array $content, string $item, string $field, mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        $allowed = array_column(ContentRepository::options($content, $item, $field), 'value');
        if (Schema::isMulti($item, $field)) {
            // a single value from a client of the previous version (nummer was single choice)
            if ($field === Schema::F_MULTI_FIELD && \is_string($value)) {
                return \in_array($value, $allowed, true);
            }
            if (!\is_array($value) || !array_is_list($value) || \count($value) > \count($allowed)) {
                return false;
            }
            foreach ($value as $v) {
                if (!\is_string($v) || !\in_array($v, $allowed, true)) {
                    return false;
                }
            }

            return true;
        }

        return \is_string($value) && \in_array($value, $allowed, true);
    }

    public function answers(Request $req): Response
    {
        $ctx = $this->auth($req);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $list = $req->json();
        if (\is_array($list) && isset($list['answers'])) {
            $list = $list['answers'];
        }
        if (!\is_array($list) || !array_is_list($list) || \count($list) > 300) {
            return Response::error('bad_request', 'Ungültige Daten', 400);
        }
        try {
            $content = $this->content->load((string) $ctx['variant']);
        } catch (ContentException) {
            return Response::error('content_error', 'Inhalte nicht verfügbar', 503);
        }
        $code = (string) $ctx['candidate_code'];
        $parts = self::partsOf($ctx);
        $now = Clock::now();
        $accepted = [];
        $rejected = [];
        foreach ($list as $i => $a) {
            if (!\is_array($a) || !\is_string($a['item'] ?? null) || !\is_string($a['field'] ?? null) || !\is_int($a['clientTs'] ?? null)) {
                $rejected[] = ['index' => $i, 'reason' => 'malformed'];
                continue;
            }
            $item = $a['item'];
            $field = $a['field'];
            $value = $a['value'] ?? null;
            if (!Schema::isAnswerField($item, $field) || !self::validValue($content, $item, $field, $value)) {
                $rejected[] = ['index' => $i, 'reason' => 'invalid'];
                continue;
            }
            $part = (string) Schema::partOf($item);
            if (!isset($parts[$part])) {
                $rejected[] = ['index' => $i, 'reason' => 'part_not_started'];
                Logger::warning('answer for part not started', ['candidate' => $code, 'part' => $part]);
                continue;
            }
            $started = Clock::fromMs((int) $parts[$part]['startedAt']);
            $ends = Clock::fromMs((int) $parts[$part]['endsAt']);
            $clientTs = Clock::fromMs($a['clientTs']);
            // Client clock may deviate slightly; never trust a timestamp from the future.
            if ($clientTs > $now) {
                if ($clientTs > $now->modify('+5 seconds')) {
                    Logger::warning('client timestamp in the future', ['candidate' => $code, 'deltaMs' => Clock::toMs($clientTs) - Clock::toMs($now)]);
                }
                $clientTs = $now;
            }
            if ($clientTs < $started->modify('-5 seconds') || !TimeWindow::accepts($ends, $clientTs)) {
                $rejected[] = ['index' => $i, 'reason' => 'outside_window'];
                Logger::warning('answer outside window', ['candidate' => $code, 'item' => $item, 'deltaMs' => Clock::toMs($clientTs) - Clock::toMs($ends)]);
                continue;
            }
            $late = !TimeWindow::accepts($ends, $now);
            if ($late) {
                Logger::info('answer synchronised after window', ['candidate' => $code, 'item' => $item, 'delayMs' => Clock::toMs($now) - Clock::toMs($ends)]);
            }
            Db::exec(
                'INSERT INTO answers (candidate_code, item, field, value, client_ts, server_ts, late) VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    value = IF(VALUES(client_ts) >= client_ts, VALUES(value), value),
                    late = IF(VALUES(client_ts) >= client_ts, VALUES(late), late),
                    server_ts = IF(VALUES(client_ts) >= client_ts, VALUES(server_ts), server_ts),
                    client_ts = GREATEST(client_ts, VALUES(client_ts))',
                [$code, $item, $field, AnswerStore::encode($value), Clock::toDb($clientTs), Clock::toDb($now), $late ? 1 : 0],
            );
            $accepted[] = $i;
        }
        Db::exec('UPDATE candidates SET last_sync = ? WHERE code = ?', [Clock::toDb($now), $code]);
        if ($ctx['cstatus'] === 'abgeschlossen' && $accepted !== []) {
            try {
                AnswerStore::recompute($code);
            } catch (ContentException) {
                // results are recomputed later from the admin
            }
        }

        return Response::json(['accepted' => $accepted, 'rejected' => $rejected, 'serverTime' => Clock::nowMs()]);
    }

    public function submit(Request $req): Response
    {
        $ctx = $this->auth($req);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $code = (string) $ctx['candidate_code'];
        $parts = self::partsOf($ctx);
        $now = Clock::now();
        if (!isset($parts['3']) || Clock::fromMs((int) $parts['3']['endsAt'])->modify('-2 seconds') > $now) {
            return Response::error('too_early', 'Die Übung ist noch nicht beendet.', 409);
        }
        $body = $req->json();
        $hash = \is_array($body) && \is_string($body['hash'] ?? null) && preg_match('/^[0-9a-f]{64}$/', $body['hash']) === 1 ? $body['hash'] : null;
        Db::exec(
            "UPDATE candidates SET status = 'abgeschlossen', submit_hash = COALESCE(?, submit_hash), submitted_at = COALESCE(submitted_at, ?), current_part = 'Abschluss' WHERE code = ?",
            [$hash, Clock::toDb($now), $code],
        );
        Db::exec('UPDATE parts SET submitted_at = COALESCE(submitted_at, ?) WHERE candidate_code = ?', [Clock::toDb($now), $code]);
        try {
            AnswerStore::recompute($code);
        } catch (ContentException $e) {
            Logger::error('scoring failed', ['candidate' => $code, 'file' => $e->fileName]);
        }
        $serverHash = (string) Db::value('SELECT server_hash FROM candidates WHERE code = ?', [$code]);
        if ($hash !== null && $hash !== $serverHash) {
            Logger::warning('hash mismatch on submit', ['candidate' => $code]);
        }

        // Never return points here.
        return Response::json(['ok' => true, 'hashMatches' => $hash !== null && $hash === $serverHash]);
    }

    public function pdf(Request $req): Response
    {
        $ctx = $this->auth($req);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $code = (string) $ctx['candidate_code'];
        $f = $req->files['pdf'] ?? null;
        if (!\is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !\is_string($f['tmp_name'] ?? null)) {
            return Response::error('bad_upload', 'Keine Datei empfangen', 400);
        }
        $size = (int) ($f['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_PDF_BYTES) {
            return Response::error('too_large', 'Datei zu groß', 413);
        }
        $head = (string) file_get_contents($f['tmp_name'], false, null, 0, 5);
        $mime = \function_exists('mime_content_type') ? (string) mime_content_type($f['tmp_name']) : 'application/pdf';
        if ($head !== '%PDF-' || $mime !== 'application/pdf') {
            return Response::error('bad_type', 'Nur PDF-Dateien sind erlaubt', 415);
        }
        $dir = Config::storageDir() . '/pdfs';
        if (!is_dir($dir) && !mkdir($dir, 0o750, true) && !is_dir($dir)) {
            return Response::error('storage', 'Speichern nicht möglich', 500);
        }
        $sha = (string) hash_file('sha256', $f['tmp_name']);
        $existing = Db::value('SELECT id FROM pdfs WHERE candidate_code = ? AND sha256 = ?', [$code, $sha]);
        if ($existing !== null) {
            return Response::json(['ok' => true, 'duplicate' => true]);
        }
        $name = \sprintf('%s_%s_%s.pdf', $code, gmdate('Ymd\THis'), substr($sha, 0, 8));
        $target = $dir . '/' . $name;
        $moved = \PHP_SAPI === 'cli' ? rename($f['tmp_name'], $target) : move_uploaded_file($f['tmp_name'], $target);
        if (!$moved) {
            return Response::error('storage', 'Speichern nicht möglich', 500);
        }
        @chmod($target, 0o640);
        Db::exec(
            'INSERT INTO pdfs (candidate_code, path, sha256, size, uploaded_at) VALUES (?, ?, ?, ?, ?)',
            [$code, 'pdfs/' . $name, $sha, $size, Clock::toDb(Clock::now())],
        );
        Logger::info('pdf uploaded', ['candidate' => $code, 'size' => $size]);

        return Response::json(['ok' => true]);
    }
}

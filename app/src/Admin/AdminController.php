<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Admin;

use App\Content\ContentException;
use App\Content\ContentRepository;
use App\Content\Schema;
use App\Domain\HandCode;
use App\Domain\IdCheck;
use App\Domain\Variant;
use App\Exam\AnswerStore;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Infra\Clock;
use App\Infra\Config;
use App\Infra\Db;
use App\Scoring\KeyRepository;

/**
 * Server-rendered admin backend (/admin/*).
 */
final class AdminController
{
    public function register(Router $r): void
    {
        $r->add('GET', '/admin', fn (Request $q) => $this->guard($q, null, fn () => Response::redirect('/admin/runs')));
        $r->add('GET', '/admin/', fn (Request $q) => Response::redirect('/admin/runs'));
        $r->add('GET', '/admin/login', fn (Request $q) => $this->loginForm($q));
        $r->add('POST', '/admin/login', fn (Request $q) => $this->login($q));
        $r->add('POST', '/admin/logout', fn (Request $q) => $this->guard($q, null, function () {
            Audit::log('logout', []);
            Auth::logout();

            return Response::redirect('/admin/login');
        }));

        $r->add('GET', '/admin/runs', fn (Request $q) => $this->guard($q, null, fn () => $this->runs()));
        $r->add('POST', '/admin/runs/{id}/status', fn (Request $q) => $this->guard($q, null, fn () => $this->runStatus($q)));
        $r->add('POST', '/admin/runs/{id}/edit', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->runEdit($q)));
        $r->add('POST', '/admin/runs/{id}/delete', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->runDelete($q)));
        $r->add('POST', '/admin/rehearsal', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->rehearsal($q)));
        $r->add('POST', '/admin/runs', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->runCreate($q)));

        $r->add('GET', '/admin/live', fn (Request $q) => $this->guard($q, null, fn () => $this->live($q)));
        $r->add('GET', '/admin/api/live', fn (Request $q) => $this->guard($q, null, fn () => Response::json(Service::live((int) $q->input('run', '0')))));

        $r->add('GET', '/admin/ids', fn (Request $q) => $this->guard($q, null, fn () => $this->ids()));
        $r->add('POST', '/admin/ids/draw', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->drawIds($q)));
        $r->add('POST', '/admin/ids/{code}', fn (Request $q) => $this->guard($q, null, fn () => $this->candidateAction($q)));

        $r->add('GET', '/admin/results', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->results($q)));
        $r->add('GET', '/admin/results.csv', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->resultsCsv($q)));
        $r->add('POST', '/admin/results/recompute', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->recompute()));
        $r->add('GET', '/admin/pdf/{code}', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->pdf($q)));
        $r->add('GET', '/admin/analysis', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->analysis($q)));
        $r->add('GET', '/admin/manual/{code}', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->manualForm($q)));
        $r->add('POST', '/admin/manual/{code}/check', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->manualCheck($q)));
        $r->add('POST', '/admin/manual/{code}', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->manualSave($q)));
        $r->add('GET', '/admin/solution/{variant}', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->solution($q)));
        $r->add('GET', '/admin/content', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->contentCheck()));

        $r->add('GET', '/admin/data', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->page('data', 'nav.data', [])));
        $r->add('GET', '/admin/data/backup', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->backup()));
        $r->add('POST', '/admin/data/delete', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->deleteAll($q)));

        $r->add('GET', '/admin/users', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->users()));
        $r->add('POST', '/admin/users', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->userCreate($q)));
        $r->add('POST', '/admin/users/{id}/delete', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->userDelete($q)));
        $r->add('POST', '/admin/users/{id}/password', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->userPassword($q)));
        $r->add('GET', '/admin/settings', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->settings()));
        $r->add('POST', '/admin/settings', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->settingsSave($q)));
        $r->add('POST', '/admin/account/password', fn (Request $q) => $this->guard($q, null, fn () => $this->changePassword($q)));
        $r->add('GET', '/admin/account', fn (Request $q) => $this->guard($q, null, fn () => $this->page('account', 'nav.account', [])));
        $r->add('GET', '/admin/audit', fn (Request $q) => $this->guard($q, 'testleitung', fn () => $this->page('audit', 'nav.audit', [
            'entries' => Db::all('SELECT * FROM audit_log ORDER BY id DESC LIMIT 500'),
        ])));
    }

    // ------------------------------------------------------------ helpers

    /** @param \Closure(): Response $fn */
    private function guard(Request $req, ?string $role, \Closure $fn): Response
    {
        Auth::start($req);
        if (Auth::user() === null) {
            if ($req->method === 'GET' && !str_starts_with($req->path, '/admin/api/')) {
                return Response::redirect('/admin/login');
            }

            return Response::error('unauthorized', View::t('login.required'), 401);
        }
        if ($req->method === 'POST' && !Auth::checkCsrf($req)) {
            return Response::html(View::page('message', ['title' => View::t('error.title'), 'message' => View::t('error.csrf')]), 400);
        }
        if ($role === 'testleitung' && !Auth::isLead()) {
            return Response::html(View::page('message', ['title' => View::t('error.title'), 'message' => View::t('error.forbidden')]), 403);
        }

        return $fn();
    }

    /** @param array<string, mixed> $vars */
    private function page(string $template, string $titleKey, array $vars, int $status = 200): Response
    {
        $vars['title'] = View::t($titleKey);
        $vars['flash'] = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        return Response::html(View::page($template, $vars), $status);
    }

    private function flash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    /** @param array<string, scalar> $replace */
    private function back(string $to, string $type, string $messageKey, array $replace = []): Response
    {
        $this->flash($type, View::t($messageKey, $replace));

        return Response::redirect($to);
    }

    /** @return list<array<string, mixed>> */
    private static function allRuns(): array
    {
        return Db::all('SELECT r.*, (SELECT COUNT(*) FROM candidates c WHERE c.run_id = r.id) AS n FROM runs r ORDER BY r.is_rehearsal, r.starts_at, r.id');
    }

    // -------------------------------------------------------------- login

    private function loginForm(Request $req, ?string $error = null): Response
    {
        Auth::start($req);
        if (Auth::user() !== null) {
            return Response::redirect('/admin/runs');
        }

        return Response::html(View::page('login', ['title' => View::t('login.title'), 'error' => $error, 'bare' => true]), $error === null ? 200 : 401);
    }

    private function login(Request $req): Response
    {
        Auth::start($req);
        if (!Auth::checkCsrf($req)) {
            return $this->loginForm($req, View::t('error.csrf'));
        }
        $err = Auth::attempt($req, $req->input('username'), (string) ($req->post['password'] ?? ''));
        if ($err !== null) {
            return $this->loginForm($req, View::t($err));
        }

        return Response::redirect('/admin/runs');
    }

    // --------------------------------------------------------------- runs

    private function runs(): Response
    {
        return $this->page('runs', 'nav.runs', ['runs' => self::allRuns()]);
    }

    private function runStatus(Request $req): Response
    {
        $id = (int) $req->param('id');
        $to = $req->input('to');
        $run = Db::one('SELECT * FROM runs WHERE id = ?', [$id]);
        // One step "Lauf starten": login and exercise begin together. "freigeschaltet" only
        // remains for runs from the previous version.
        $allowed = [
            'geplant' => ['laeuft'],
            'freigeschaltet' => ['laeuft', 'geplant'],
            'laeuft' => ['beendet'],
            'beendet' => ['laeuft'],
        ];
        if ($run === null || !\in_array($to, $allowed[(string) $run['status']] ?? [], true)) {
            return $this->back('/admin/runs', 'error', 'error.invalid_action');
        }
        // Reopening a finished run or going back to "planned" is reserved for the lead role.
        if (($run['status'] === 'beendet' || $to === 'geplant') && !Auth::isLead()) {
            return $this->back('/admin/runs', 'error', 'error.forbidden');
        }
        Service::setRunStatus($id, $to);
        Audit::log('run.status', ['run' => $id, 'from' => $run['status'], 'to' => $to]);
        $back = $req->input('back') === 'live' ? '/admin/live?run=' . $id : '/admin/runs';

        return $this->back($back, 'ok', 'run.status_changed', ['run' => $id, 'status' => View::t('rstatus.' . $to)]);
    }

    private function runEdit(Request $req): Response
    {
        $id = (int) $req->param('id');
        $variant = $req->input('variant');
        $date = $req->input('date');
        $time = $req->input('time');
        if (!Variant::isValid($variant) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || preg_match('/^\d{2}:\d{2}$/', $time) !== 1) {
            return $this->back('/admin/runs', 'error', 'error.invalid_input');
        }
        $run = Db::one('SELECT status FROM runs WHERE id = ?', [$id]);
        if ($run === null || $run['status'] === 'laeuft') {
            return $this->back('/admin/runs', 'error', 'run.edit_running');
        }
        $local = new \DateTimeImmutable($date . ' ' . $time, Config::timezone());
        Db::exec('UPDATE runs SET variant = ?, date = ?, starts_at = ? WHERE id = ?', [$variant, $date, Clock::toDb($local), $id]);
        Audit::log('run.edit', ['run' => $id, 'variant' => $variant, 'date' => $date, 'time' => $time]);

        return $this->back('/admin/runs', 'ok', 'run.saved', ['run' => $id]);
    }

    private function rehearsal(Request $req): Response
    {
        $variant = $req->input('variant', 'A');
        $scale = (float) str_replace(',', '.', $req->input('scale', '1'));
        $count = (int) $req->input('count', '5');
        if (!Variant::isValid($variant) || $count < 1 || $count > 10) {
            return $this->back('/admin/runs', 'error', 'error.invalid_input');
        }
        $id = Service::createRehearsal($variant, $scale, $count);
        Audit::log('run.rehearsal', ['run' => $id, 'variant' => $variant, 'scale' => $scale, 'count' => $count]);

        return $this->back('/admin/ids', 'ok', 'run.rehearsal_created', ['run' => $id]);
    }

    private function runCreate(Request $req): Response
    {
        try {
            $id = Service::createRun($req->input('date'), $req->input('time'), $req->input('variant'));
        } catch (\InvalidArgumentException|\RangeException) {
            return $this->back('/admin/runs', 'error', 'error.invalid_input');
        }
        Audit::log('run.create', ['run' => $id, 'date' => $req->input('date'), 'time' => $req->input('time'), 'variant' => $req->input('variant')]);

        return $this->back('/admin/runs', 'ok', 'run.created', ['run' => $id]);
    }

    private function runDelete(Request $req): Response
    {
        $id = (int) $req->param('id');
        try {
            Service::deleteRun($id);
        } catch (\DomainException) {
            return $this->back('/admin/runs', 'error', 'run.delete_started', ['run' => $id]);
        } catch (\InvalidArgumentException) {
            return $this->back('/admin/runs', 'error', 'error.invalid_action');
        }
        Audit::log('run.delete', ['run' => $id]);

        return $this->back('/admin/runs', 'ok', 'run.deleted', ['run' => $id]);
    }

    // --------------------------------------------------------------- live

    private function live(Request $req): Response
    {
        $runs = self::allRuns();
        $runId = (int) $req->input('run', '0');
        // default: the running run, otherwise the next planned one (so it can be started here)
        foreach ($runId === 0 ? ['laeuft', 'freigeschaltet', 'geplant'] : [] as $status) {
            foreach ($runs as $r) {
                if ($r['status'] === $status) {
                    $runId = (int) $r['id'];
                    break 2;
                }
            }
        }

        return $this->page('live', 'nav.live', ['runs' => $runs, 'runId' => $runId, 'data' => Service::live($runId), 'csrf' => Auth::csrf()]);
    }

    // ---------------------------------------------------------------- ids

    private function ids(): Response
    {
        $candidates = Db::all('SELECT c.*, r.variant, r.is_rehearsal, (SELECT COUNT(*) FROM tokens t WHERE t.candidate_code = c.code AND t.expires_at > ?) AS seat
                               FROM candidates c LEFT JOIN runs r ON r.id = c.run_id ORDER BY c.run_id, c.code', [Clock::toDb(Clock::now())]);

        return $this->page('ids', 'nav.ids', ['candidates' => $candidates, 'runs' => self::allRuns()]);
    }

    private function drawIds(Request $req): Response
    {
        $perRun = (int) $req->input('per_run', '5');
        $run = $req->input('run', 'all');
        if ($perRun < 1 || $perRun > 10) {
            return $this->back('/admin/ids', 'error', 'error.invalid_input');
        }
        $regular = Service::regularRunIds();
        if ($run === 'all') {
            $runIds = $regular;
        } elseif (preg_match('/^\d+$/', $run) === 1 && \in_array((int) $run, $regular, true)) {
            $runIds = [(int) $run];
        } else {
            return $this->back('/admin/ids', 'error', 'error.invalid_input');
        }
        try {
            $drawn = Service::drawIds($runIds, $perRun);
        } catch (\RangeException) {
            return $this->back('/admin/ids', 'error', 'ids.pool_exhausted');
        }
        $n = array_sum(array_map('count', $drawn));
        Audit::log('ids.draw', ['run' => $run, 'perRun' => $perRun, 'count' => $n]);

        return $this->back('/admin/ids', 'ok', 'ids.drawn', ['n' => $n]);
    }

    private function candidateAction(Request $req): Response
    {
        $code = $req->param('code');
        $back = $req->input('back') === 'live' ? '/admin/live?run=' . (int) $req->input('run') : '/admin/ids';
        if (!IdCheck::isWellFormed($code) || Db::one('SELECT code FROM candidates WHERE code = ?', [$code]) === null) {
            return $this->back($back, 'error', 'error.invalid_input');
        }
        $action = $req->input('action');
        switch ($action) {
            case 'ext':
                $pct = (int) $req->input('ext', '0');
                if ($pct < 0 || $pct > 200) {
                    return $this->back($back, 'error', 'error.invalid_input');
                }
                if ((int) Db::value('SELECT COUNT(*) FROM parts WHERE candidate_code = ?', [$code]) > 0) {
                    return $this->back($back, 'error', 'ids.ext_started');
                }
                Db::exec('UPDATE candidates SET time_ext_pct = ? WHERE code = ?', [$pct, $code]);
                Audit::log('candidate.ext', ['code' => $code, 'pct' => $pct]);

                return $this->back($back, 'ok', 'ids.ext_saved', ['code' => $code, 'pct' => $pct]);
            case 'reset':
                Service::resetSeat($code);
                Audit::log('candidate.reset_seat', ['code' => $code]);

                return $this->back($back, 'ok', 'ids.seat_reset', ['code' => $code]);
            case 'lock':
            case 'unlock':
                if (!Auth::isLead()) {
                    return $this->back($back, 'error', 'error.forbidden');
                }
                Db::exec('UPDATE candidates SET locked = ? WHERE code = ?', [$action === 'lock' ? 1 : 0, $code]);
                Audit::log('candidate.' . $action, ['code' => $code]);

                return $this->back($back, 'ok', 'ids.' . $action . 'ed', ['code' => $code]);
            case 'run':
                if (!Auth::isLead()) {
                    return $this->back($back, 'error', 'error.forbidden');
                }
                $runId = (int) $req->input('run_id');
                if (Db::one('SELECT id FROM runs WHERE id = ?', [$runId]) === null) {
                    return $this->back($back, 'error', 'error.invalid_input');
                }
                if ((int) Db::value('SELECT COUNT(*) FROM parts WHERE candidate_code = ?', [$code]) > 0) {
                    return $this->back($back, 'error', 'ids.run_started');
                }
                Db::exec('UPDATE candidates SET run_id = ? WHERE code = ?', [$runId, $code]);
                Db::exec('DELETE FROM tokens WHERE candidate_code = ?', [$code]);
                Audit::log('candidate.run', ['code' => $code, 'run' => $runId]);

                return $this->back($back, 'ok', 'ids.run_saved', ['code' => $code, 'run' => $runId]);
        }

        return $this->back($back, 'error', 'error.invalid_action');
    }

    // ------------------------------------------------------------ results

    private function results(Request $req): Response
    {
        $run = $req->input('run');
        $variant = $req->input('variant');
        $rows = Reports::results($run === '' ? null : (int) $run, Variant::isValid($variant) ? $variant : null);

        return $this->page('results', 'nav.results', ['rows' => $rows, 'runs' => self::allRuns(), 'run' => $run, 'variant' => $variant]);
    }

    private function resultsCsv(Request $req): Response
    {
        $run = $req->input('run');
        $variant = $req->input('variant');
        $rows = Reports::results($run === '' ? null : (int) $run, Variant::isValid($variant) ? $variant : null);
        Audit::log('results.export', ['rows' => \count($rows)]);

        return Response::download(Reports::csv($rows), 'ergebnisse_' . Clock::local(Clock::now(), 'Y-m-d_His') . '.csv', 'text/csv; charset=utf-8');
    }

    private function recompute(): Response
    {
        $n = 0;
        try {
            foreach (Db::all('SELECT code FROM candidates WHERE run_id IS NOT NULL') as $c) {
                AnswerStore::recompute((string) $c['code']);
                $n++;
            }
        } catch (ContentException $e) {
            $this->flash('error', View::t('content.invalid') . ' ' . $e->getMessage());

            return Response::redirect('/admin/results');
        }
        Audit::log('results.recompute', ['count' => $n]);

        return $this->back('/admin/results', 'ok', 'results.recomputed', ['n' => $n]);
    }

    private function pdf(Request $req): Response
    {
        $code = $req->param('code');
        $row = Db::one('SELECT path FROM pdfs WHERE candidate_code = ? ORDER BY id DESC LIMIT 1', [$code]);
        $path = $row === null ? null : Config::storageDir() . '/' . $row['path'];
        if ($path === null || !is_file($path)) {
            return Response::html(View::page('message', ['title' => View::t('error.title'), 'message' => View::t('results.no_pdf')]), 404);
        }
        Audit::log('pdf.view', ['code' => $code]);

        return Response::sendFile($path, 'antworten_' . $code . '.pdf', 'application/pdf');
    }

    private function analysis(Request $req): Response
    {
        $variant = $req->input('variant', 'A');
        if (!Variant::isValid($variant)) {
            $variant = 'A';
        }
        try {
            $data = Reports::itemAnalysis($variant);
        } catch (ContentException $e) {
            return $this->page('message', 'nav.analysis', ['message' => View::t('content.invalid') . ' ' . $e->getMessage()]);
        }

        return $this->page('analysis', 'nav.analysis', ['data' => $data, 'variant' => $variant]);
    }

    // -------------------------------------------------------------- manual

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: string}|Response */
    private function manualContext(string $code): array|Response
    {
        $row = Db::one('SELECT c.code, r.variant FROM candidates c JOIN runs r ON r.id = c.run_id WHERE c.code = ?', [$code]);
        if ($row === null) {
            return $this->back('/admin/results', 'error', 'error.invalid_input');
        }
        try {
            $repo = new ContentRepository();
            $content = $repo->load((string) $row['variant']);
            $key = (new KeyRepository($repo))->load((string) $row['variant']);
        } catch (ContentException $e) {
            return $this->page('message', 'nav.manual', ['message' => View::t('content.invalid') . ' ' . $e->getMessage()]);
        }

        return [$content, $key, (string) $row['variant']];
    }

    /** @param array<string, mixed> $extra handcode, preview, codeError */
    private function manualPage(string $code, array $extra = []): Response
    {
        $ctx = $this->manualContext($code);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        [$content, , $variant] = $ctx;
        $c = Db::one('SELECT manual_hash, server_hash, submit_hash FROM candidates WHERE code = ?', [$code]);

        return $this->page('manual', 'nav.manual', $extra + [
            'code' => $code, 'variant' => $variant, 'content' => $content, 'answers' => AnswerStore::manual($code), 'candidate' => $c,
            'handcode' => '', 'preview' => null, 'codeError' => null,
        ]);
    }

    private function manualForm(Request $req): Response
    {
        return $this->manualPage($req->param('code'));
    }

    /**
     * Decodes and checks a hand-evaluation code against the candidate (ID, variant, options).
     *
     * @return array<string, array<string, string|list<string>>>|string answers or an error text
     */
    private function decodeHandCode(string $code, string $text): array|string
    {
        $ctx = $this->manualContext($code);
        if ($ctx instanceof Response) {
            return View::t('error.invalid_input');
        }
        [$content, , $variant] = $ctx;
        try {
            $d = HandCode::decode($text);
        } catch (\InvalidArgumentException $e) {
            return View::t($e->getMessage() === 'checksum' ? 'manual.err_checksum' : 'manual.err_format');
        }
        if ($d['code'] !== $code) {
            return View::t('manual.err_id', ['other' => $d['code'], 'code' => $code]);
        }
        if ($d['variant'] !== $variant) {
            return View::t('manual.err_variant', ['other' => $d['variant'], 'code' => $code, 'variant' => $variant]);
        }
        foreach ($d['answers'] as $item => $fields) {
            foreach ($fields as $field => $value) {
                $allowed = array_column(ContentRepository::options($content, $item, $field), 'value');
                foreach (\is_array($value) ? $value : [$value] as $v) {
                    if (!\in_array($v, $allowed, true)) {
                        return View::t('manual.err_format');
                    }
                }
            }
        }

        return $d['answers'];
    }

    private function manualCheck(Request $req): Response
    {
        $code = $req->param('code');
        $text = trim($req->input('handcode'));
        $answers = $this->decodeHandCode($code, $text);

        return \is_string($answers)
            ? $this->manualPage($code, ['handcode' => $text, 'codeError' => $answers])
            : $this->manualPage($code, ['handcode' => $text, 'preview' => $answers]);
    }

    private function manualSave(Request $req): Response
    {
        $code = $req->param('code');
        $text = trim($req->input('handcode'));
        $answers = $this->decodeHandCode($code, $text);
        if (\is_string($answers)) {
            return $this->manualPage($code, ['handcode' => $text, 'codeError' => $answers]);
        }
        $now = Clock::toDb(Clock::now());
        $uid = Auth::user()['id'] ?? null;
        Db::tx(function () use ($code, $answers, $now, $uid): void {
            Db::exec('DELETE FROM manual_answers WHERE candidate_code = ?', [$code]);
            foreach ($answers as $item => $fields) {
                foreach ($fields as $field => $value) {
                    Db::exec(
                        'INSERT INTO manual_answers (candidate_code, item, field, value, entered_by, entered_at) VALUES (?, ?, ?, ?, ?, ?)',
                        [$code, $item, $field, AnswerStore::encode($value), $uid, $now],
                    );
                }
            }
        });
        AnswerStore::recompute($code);
        Audit::log('manual.save', ['code' => $code, 'source' => 'code']);

        return $this->back('/admin/manual/' . $code, 'ok', 'manual.saved', ['code' => $code]);
    }

    private function solution(Request $req): Response
    {
        $variant = $req->param('variant');
        if (!Variant::isValid($variant)) {
            return $this->back('/admin/results', 'error', 'error.invalid_input');
        }
        try {
            $repo = new ContentRepository();
            $content = $repo->load($variant);
            $key = (new KeyRepository($repo))->load($variant);
        } catch (ContentException $e) {
            return $this->page('message', 'nav.solution', ['message' => View::t('content.invalid') . ' ' . $e->getMessage()]);
        }
        Audit::log('solution.view', ['variant' => $variant]);

        return $this->page('solution', 'nav.solution', ['variant' => $variant, 'content' => $content, 'key' => $key, 'print' => true]);
    }

    private function contentCheck(): Response
    {
        $repo = new ContentRepository();
        $keys = new KeyRepository($repo);
        $status = [];
        foreach (Variant::ALL as $v) {
            $entry = ['variant' => $v, 'dir' => $repo->dir(), 'content' => 'ok', 'key' => 'ok', 'errors' => []];
            try {
                $repo->load($v);
            } catch (ContentException $e) {
                $entry['content'] = 'error';
                $entry['errors'] = array_merge($entry['errors'], $e->errors);
            }
            if ($entry['content'] === 'ok') {
                try {
                    $keys->load($v);
                } catch (ContentException $e) {
                    $entry['key'] = 'error';
                    $entry['errors'] = array_merge($entry['errors'], $e->errors);
                }
            } else {
                $entry['key'] = 'skipped';
            }
            $status[] = $entry;
        }

        return $this->page('content', 'nav.content', ['status' => $status]);
    }

    // ---------------------------------------------------------------- data

    private function backup(): Response
    {
        Audit::log('data.backup', []);

        return Response::download(Service::backupSql(), 'vfa_backup_' . Clock::local(Clock::now(), 'Y-m-d_His') . '.sql', 'application/sql; charset=utf-8');
    }

    private function deleteAll(Request $req): Response
    {
        if ($req->input('confirm') !== 'LÖSCHEN') {
            return $this->back('/admin/data', 'error', 'data.confirm_wrong');
        }
        $n = Service::deleteAllParticipantData();
        Audit::log('data.delete_all', ['candidates' => $n]);

        return $this->back('/admin/data', 'ok', 'data.deleted', ['n' => $n]);
    }

    // --------------------------------------------------------------- users

    private function users(): Response
    {
        return $this->page('users', 'nav.users', [
            'users' => Db::all('SELECT id, username, role, created_at, last_login FROM admin_users ORDER BY username'),
        ]);
    }

    private function userCreate(Request $req): Response
    {
        $username = $req->input('username');
        $password = (string) ($req->post['password'] ?? '');
        $role = $req->input('role');
        try {
            Service::createUser($username, $password, $role);
        } catch (\DomainException) {
            return $this->back('/admin/users', 'error', 'users.exists');
        } catch (\InvalidArgumentException) {
            return $this->back('/admin/users', 'error', 'users.invalid');
        }
        Audit::log('user.create', ['username' => $username, 'role' => $role]);

        return $this->back('/admin/users', 'ok', 'users.created', ['user' => $username]);
    }

    private function userDelete(Request $req): Response
    {
        $id = (int) $req->param('id');
        if ($id === (int) (Auth::user()['id'] ?? 0)) {
            return $this->back('/admin/users', 'error', 'users.self');
        }
        $u = Db::one('SELECT username FROM admin_users WHERE id = ?', [$id]);
        Db::exec('DELETE FROM admin_users WHERE id = ?', [$id]);
        Audit::log('user.delete', ['username' => $u['username'] ?? null]);

        return $this->back('/admin/users', 'ok', 'users.deleted');
    }

    private function userPassword(Request $req): Response
    {
        $id = (int) $req->param('id');
        $u = Db::one('SELECT username FROM admin_users WHERE id = ?', [$id]);
        $password = (string) ($req->post['password'] ?? '');
        if ($u === null || mb_strlen($password) < 12) {
            return $this->back('/admin/users', 'error', 'users.invalid');
        }
        Db::exec('UPDATE admin_users SET password_hash = ? WHERE id = ?', [Auth::hashPassword($password), $id]);
        Audit::log('user.password_reset', ['username' => $u['username']]);

        return $this->back('/admin/users', 'ok', 'users.password_set', ['user' => (string) $u['username']]);
    }

    private function settings(): Response
    {
        return $this->page('settings', 'nav.settings', ['settings' => Settings::all()]);
    }

    private function settingsSave(Request $req): Response
    {
        $changed = [];
        foreach (array_keys(Settings::LEGAL) as $key) {
            $value = $req->input($key);
            if (!Settings::validUrl($value)) {
                return $this->back('/admin/settings', 'error', 'settings.invalid_url');
            }
            Settings::set($key, $value);
            $changed[$key] = $value;
        }
        Audit::log('settings.save', $changed);

        return $this->back('/admin/settings', 'ok', 'settings.saved');
    }

    private function changePassword(Request $req): Response
    {
        $uid = (int) (Auth::user()['id'] ?? 0);
        $row = Db::one('SELECT password_hash FROM admin_users WHERE id = ?', [$uid]);
        $old = (string) ($req->post['old'] ?? '');
        $new = (string) ($req->post['new'] ?? '');
        if ($row === null || !password_verify($old, (string) $row['password_hash'])) {
            return $this->back('/admin/account', 'error', 'account.old_wrong');
        }
        if (mb_strlen($new) < 12) {
            return $this->back('/admin/account', 'error', 'users.invalid');
        }
        Db::exec('UPDATE admin_users SET password_hash = ? WHERE id = ?', [Auth::hashPassword($new), $uid]);
        Audit::log('account.password', []);

        return $this->back('/admin/account', 'ok', 'account.saved');
    }
}

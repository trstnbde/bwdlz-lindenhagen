// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Runs the real PWA without a server: public/ is served from disk and /api/* is answered
// by a small in-memory stand-in. Used for component, keyboard and screenshot tests.
// Contains no key data; the content is the public sample content.

import { readFileSync, existsSync, statSync } from 'node:fs';
import { join, extname, normalize } from 'node:path';

export const ORIGIN = 'http://localhost:5999';
const PUBLIC = join(process.cwd(), 'public');
const TYPES = {
  '.html': 'text/html; charset=utf-8', '.js': 'text/javascript; charset=utf-8', '.css': 'text/css; charset=utf-8',
  '.svg': 'image/svg+xml', '.woff2': 'font/woff2', '.ttf': 'font/ttf', '.webmanifest': 'application/manifest+json', '.json': 'application/json',
};

/**
 * @param {import('@playwright/test').BrowserContext} context
 * @param {{windows?: object, lateOffset?: number, warnAt?: number, status?: string, content?: (c: object) => object,
 *          offlineVariants?: boolean}} opts  offlineVariants: /api/offline-content returns the sample content A–C
 */
export async function installMock(context, opts = {}) {
  const content = JSON.parse(readFileSync(join(process.cwd(), 'data/sample/content.A.json'), 'utf8'));
  const state = {
    status: opts.status || 'laeuft',
    parts: {},
    answers: [],
    requests: [],
    windows: opts.windows || { 1: 480, 2: 540, 3: 420 },
    lateOffset: opts.lateOffset ?? 240,
    warnAt: opts.warnAt ?? 120,
    content: opts.content ? opts.content(content) : content,
    failAnswers: false,
  };
  const info = () => ({
    code: '471',
    run: { id: 2, date: '08.12.2026', isoDate: '2026-12-08', time: '08:45', rehearsal: false },
    variant: 'A',
    windows: state.windows,
    lateOffset: state.lateOffset,
    interstitial: 10,
    grace: 10,
    warnAt: state.warnAt,
    seed: 123456789,
    serverTime: Date.now(),
  });
  const json = (route, body, status = 200) => route.fulfill({ status, contentType: 'application/json; charset=utf-8', body: JSON.stringify(body) });

  await context.route(`${ORIGIN}/**`, async (route) => {
    const req = route.request();
    const url = new URL(req.url());
    const path = url.pathname;
    if (path.startsWith('/api/')) {
      const body = req.postData() ? (() => { try { return JSON.parse(req.postData()); } catch { return null; } })() : null;
      state.requests.push({ method: req.method(), path, body, at: Date.now() });
      const now = Date.now();
      if (path === '/api/time') return json(route, { serverTime: now });
      if (path === '/api/legal') return json(route, { terms: 'https://example.org/nutzung', privacy: 'https://example.org/datenschutz', imprint: 'https://example.org/impressum' });
      if (path === '/api/offline-content') {
        if (!opts.offlineVariants) return json(route, { variants: {}, serverTime: now });
        const variants = Object.fromEntries(['A', 'B', 'C'].map((v) => [v, JSON.parse(readFileSync(join(process.cwd(), `data/sample/content.${v}.json`), 'utf8'))]));
        return json(route, { variants, windows: state.windows, warnAt: state.warnAt, runs: [{ id: 1, date: '08.12.2026', time: '08:45' }], serverTime: now });
      }
      if (path === '/api/session') return json(route, { token: 'mock-token', ...info(), parts: state.parts });
      if (path === '/api/content') return json(route, state.content);
      if (path === '/api/state') return json(route, { status: state.status, parts: state.parts, answers: [], candidateStatus: 'in_bearbeitung', ...info() });
      if (path === '/api/run-status') return json(route, { status: state.status, serverTime: now });
      let m = /^\/api\/part\/([123])\/start$/.exec(path);
      if (m) {
        const p = m[1];
        if (!state.parts[p]) {
          const startedAt = Math.min(now, body?.clientTs || now);
          state.parts[p] = { startedAt, endsAt: startedAt + state.windows[p] * 1000, lateAt: p === '1' ? startedAt + state.lateOffset * 1000 : null };
        }
        return json(route, { ...state.parts[p], part: p, serverTime: now });
      }
      m = /^\/api\/part\/([123])\/finish$/.exec(path);
      if (m) {
        const p = m[1];
        if (!state.parts[p]) return json(route, { error: 'order' }, 409);
        state.parts[p].endsAt = Math.min(state.parts[p].endsAt, body?.clientTs || now);
        return json(route, { ...state.parts[p], part: p, serverTime: now });
      }
      if (path === '/api/answers') {
        if (state.failAnswers) return route.abort('internetdisconnected');
        const list = Array.isArray(body) ? body : [];
        state.answers.push(...list);
        return json(route, { accepted: list.map((_, i) => i), rejected: [], serverTime: now });
      }
      if (path === '/api/submit' || path === '/api/pdf') return json(route, { ok: true, serverTime: now });
      return json(route, { error: 'not_found' }, 404);
    }
    let file = path === '/' ? '/app.html' : path;
    file = normalize(join(PUBLIC, decodeURIComponent(file)));
    if (!file.startsWith(PUBLIC) || !existsSync(file) || !statSync(file).isFile()) return route.fulfill({ status: 404, body: 'not found' });
    return route.fulfill({ status: 200, contentType: TYPES[extname(file)] || 'application/octet-stream', body: readFileSync(file) });
  });
  return state;
}

/** New context on the mock origin (no service worker, German locale). */
export async function mockContext(browser, viewport = { width: 1920, height: 1080 }, extra = {}) {
  return browser.newContext({
    baseURL: ORIGIN, viewport, locale: 'de-DE', timezoneId: 'Europe/Berlin', serviceWorkers: 'block', acceptDownloads: true, ...extra,
  });
}

/** Log in with ID 471 and continue to the explanation page of part 1. */
export async function login(page) {
  await page.goto('/');
  await page.locator('#digit-0').click();
  await page.keyboard.type('471');
  await page.keyboard.press('Enter');
  await page.getByRole('button', { name: 'Weiter' }).click();
}

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Participant PWA controller: login → (explanation + example → part) × 3 → done.

import { $, clear, h } from './dom.js';
import { t } from './i18n/de.js';
import { api, now, setToken, syncClock } from './api.js';
import * as store from './db.js';
import * as sync from './sync.js';
import { PARTS, BASE_WINDOWS, hashFields, answerFields, partOf } from './schema.js';
import { answerHash } from './hash.js';
import { encodeHandCode } from './handcode.js';
import { formatClock, formatTime } from './ui.js';
import { buildPdf, downloadPdf, pdfFileName } from './pdf.js';
import { renderLogin } from './views/login.js';
import { renderBrief } from './views/brief.js';
import { renderPostkorb } from './views/postkorb.js';
import { renderAntrag } from './views/antrag.js';
import { renderVergleich } from './views/vergleich.js';
import { renderDone, renderError } from './views/done.js';
import { renderOfflineSetup } from './views/offline-setup.js';
import { icon } from './icons.js';
import { fnv1a } from './shuffle.js';

/** Login ID of the auditor / emergency plan: runs the whole exercise without backend. */
const OFFLINE_ID = '999';

/** Longest time an explanation page is shown before the part starts automatically (ms). */
const BRIEF_MAX_MS = 120000;

/** Time limit for login, content and state: the exam room may answer slowly (08.12.2026: 5–11 s). */
const SLOW_TIMEOUT_MS = 20000;

/** Retries a request on network errors or timeouts (status 0): 3 attempts, 2 s apart. */
async function withRetry(fn, attempts = 3) {
  for (let i = 1; ; i++) {
    try {
      return await fn();
    } catch (e) {
      if (e.status !== 0 || i >= attempts) throw e;
      await new Promise((r) => setTimeout(r, 2000));
    }
  }
}

/** Default remaining time (s) from which the time warning is shown; the server sends warnAt. */
const WARN_DEFAULT_S = 120;

const S = {
  session: null,
  content: null,
  parts: {},
  answers: {},
  runStatus: null,
  runSeenAt: null,
  ui: {},
  flags: {},
  phaseKey: null,
  view: null,
  warned: {},
  sessionInvalid: false,
  notes: '',
};

const main = () => $('#main');

// ------------------------------------------------------------------ shell

function initShell() {
  $('#brand-name').textContent = t('brand');
  const prog = $('#progress');
  prog.setAttribute('aria-label', t('progressLabel'));
  const ol = h('ol', {});
  PARTS.forEach((p) => {
    ol.append(h('li', { class: 'progress__step', dataset: { part: p } },
      h('span', { class: 'progress__no', 'aria-hidden': 'true' }, h('span', { class: 'progress__digit' }, p), icon('check', { size: 14, strokeWidth: 3, className: 'progress__check' })),
      h('span', { class: 'visually-hidden' }, `${t('partShort', { part: p })}: `),
      h('span', { class: 'progress__name' }, t(`parts.${p}`)),
      h('span', { class: 'visually-hidden progress__state' })));
  });
  prog.replaceChildren(ol);
  $('#id-label').textContent = t('idLabel');
  sync.onStatus(renderSyncStatus);
}

async function renderLegal() {
  let links = await store.getKv('legal').catch(() => null);
  try {
    links = await api('GET', '/api/legal');
    await store.setKv('legal', links);
  } catch {
    // offline: keep the stored links
  }
  const nav = $('#legal');
  nav.setAttribute('aria-label', t('legalLabel'));
  nav.replaceChildren(...['terms', 'privacy', 'imprint']
    .filter((k) => links && typeof links[k] === 'string' && /^https?:\/\//.test(links[k]))
    .map((k) => h('a', { href: links[k], target: '_blank', rel: 'noopener noreferrer' }, t(`legal.${k}`))));
}

function renderSyncStatus(st) {
  const save = $('#save-status');
  const conn = $('#conn-status');
  if (!save) return;
  if (isOffline()) {
    save.textContent = st.lastLocal ? t('savedLocal', { time: formatTime(st.lastLocal) }) : t('offlineModeStatus');
    conn.textContent = t('offlineMode');
    conn.dataset.state = 'offline';
    return;
  }
  if (!st.online) save.textContent = t('offline');
  else if (st.pending > 0) save.textContent = t('pending', { n: st.pending });
  else if (st.lastSaved) save.textContent = t('saved', { time: formatTime(st.lastSaved) });
  else if (st.lastLocal) save.textContent = t('savedLocal', { time: formatTime(st.lastLocal) });
  else save.textContent = '';
  conn.textContent = st.online ? t('online') : t('offlineShort');
  conn.dataset.state = st.online ? 'online' : 'offline';
}

function setHeader(phase) {
  $('#id-badge').textContent = S.session ? S.session.code : '';
  $('#id-stat').hidden = !S.session;
  const current = phase?.part;
  const curIdx = PARTS.indexOf(current);
  for (const el of document.querySelectorAll('#progress .progress__step')) {
    const idx = PARTS.indexOf(el.dataset.part);
    const done = phase?.key === 'done' || (curIdx > -1 && idx < curIdx);
    const isCurrent = el.dataset.part === current && phase?.key !== 'done';
    el.classList.toggle('is-done', done);
    el.classList.toggle('is-current', isCurrent);
    if (isCurrent) el.setAttribute('aria-current', 'step');
    else el.removeAttribute('aria-current');
    el.querySelector('.progress__state').textContent = done ? ` (${t('stepDone')})` : '';
  }
  document.title = phase?.part && phase.key !== 'done'
    ? `${t('partTitle', { part: phase.part, name: t(`parts.${phase.part}`) })} – ${t('brand')}`
    : t('brand');
}

function announce(text) {
  const a = $('#announcer');
  a.textContent = '';
  setTimeout(() => { a.textContent = text; }, 50);
}

function showBanner(text, kind = 'warn') {
  const area = $('#banner-area');
  area.replaceChildren(h('div', { class: `banner banner--${kind}` }, text));
}

function clearBanner() {
  $('#banner-area').replaceChildren();
}

// ------------------------------------------------------------ persistence

async function persist(key) {
  const map = { parts: S.parts, ui: S.ui, flags: S.flags, runSeenAt: S.runSeenAt, session: S.session };
  await store.setKv(key, map[key]);
}

async function loadLocal() {
  S.session = await store.getKv('session');
  S.content = await store.getKv('content');
  S.parts = (await store.getKv('parts')) || {};
  S.ui = (await store.getKv('ui')) || {};
  S.flags = (await store.getKv('flags')) || {};
  S.runSeenAt = (await store.getKv('runSeenAt')) || null;
  S.notes = (await store.getKv('notes')) || '';
  await reloadAnswers();
}

async function reloadAnswers() {
  const all = await store.allAnswers();
  S.answers = {};
  for (const [item, fields] of Object.entries(all)) {
    S.answers[item] = {};
    for (const [f, v] of Object.entries(fields)) S.answers[item][f] = v.value;
  }
}

async function applyState(st) {
  S.runStatus = st.status;
  const info = { ...S.session };
  for (const k of ['code', 'run', 'variant', 'windows', 'lateOffset', 'interstitial', 'grace', 'seed']) if (st[k] !== undefined) info[k] = st[k];
  S.session = info;
  await persist('session');
  for (const [p, v] of Object.entries(st.parts || {})) {
    const local = S.parts[p];
    // a part finished early here whose "finish" job is still queued keeps its local end
    S.parts[p] = local?.finishedEarly && local.endsAt < v.endsAt ? { ...v, endsAt: local.endsAt, finishedEarly: true } : v;
  }
  await persist('parts');
  if (Array.isArray(st.answers) && st.answers.length) {
    await store.mergeServerAnswers(st.answers);
    await reloadAnswers();
  }
  if (st.candidateStatus === 'abgeschlossen' && !S.flags.finished) {
    S.flags.finished = true;
    S.flags.serverFinished = true;
    await persist('flags');
  }
  if (st.status === 'laeuft' && !S.runSeenAt) {
    S.runSeenAt = now();
    await persist('runSeenAt');
  }
}

// -------------------------------------------------------------- sync jobs

function dropOnClientError(e) {
  // 4xx except "not yet" conflicts and rate limits are final
  if (e.status >= 400 && e.status < 500 && e.status !== 409 && e.status !== 429) return true;
  throw e;
}

/** Is the job from the session currently shown (not from a candidate before "Neu starten")? */
const isCurrent = (job) => !!S.session?.token && job.token === S.session.token;

sync.registerJob('start', async (job) => {
  try {
    const r = await api('POST', `/api/part/${job.part}/start`, { clientTs: job.clientTs }, { token: job.token });
    if (isCurrent(job)) {
      S.parts[job.part] = { startedAt: r.startedAt, endsAt: r.endsAt, lateAt: r.lateAt };
      await persist('parts');
    }
    return true;
  } catch (e) {
    if (e.status === 409) {
      // "order": the previous part is unknown to the server (its start job was lost).
      // Re-register it once, otherwise this job could never succeed.
      const prev = PARTS[PARTS.indexOf(job.part) - 1];
      if (e.code === 'order' && prev && isCurrent(job) && S.parts[prev]) {
        try {
          await api('POST', `/api/part/${prev}/start`, { clientTs: S.parts[prev].startedAt }, { token: job.token });
        } catch {
          // retried with backoff by the queue
        }
      }
      return false;
    }
    return dropOnClientError(e);
  }
});

sync.registerJob('finish', async (job) => {
  try {
    // The local end stays as it is: the server bounds its end only by the late message.
    await api('POST', `/api/part/${job.part}/finish`, { clientTs: job.clientTs }, { token: job.token });
    return true;
  } catch (e) {
    if (e.status === 409) return false;
    return dropOnClientError(e);
  }
});

sync.registerJob('submit', async (job) => {
  try {
    await api('POST', '/api/submit', { hash: job.hash }, { token: job.token });
    return true;
  } catch (e) {
    if (e.status === 409) return false;
    return dropOnClientError(e);
  }
});

sync.registerJob('pdf', async (job) => {
  // The PDF travels inside the job, so it survives "Neu starten".
  const bytes = job.bytes;
  if (!bytes) return true;
  const form = new FormData();
  form.append('pdf', new Blob([bytes], { type: 'application/pdf' }), job.name || 'antworten.pdf');
  try {
    await api('POST', '/api/pdf', undefined, { form, timeout: 30000, token: job.token });
    return true;
  } catch (e) {
    return dropOnClientError(e);
  }
});

sync.setFatalHandler(() => {
  if (S.session?.token && !S.flags.finished && !S.sessionInvalid) {
    S.sessionInvalid = true;
    showBanner(t('errorSession'), 'error');
  }
});

// ------------------------------------------------------------- exam logic

function currentPart() {
  return S.phaseKey && S.phaseKey.startsWith('part-') ? S.phaseKey.slice(5) : null;
}

let notesTimer = null;

/**
 * Controller context handed to the views (views never talk to the API or IndexedDB directly):
 * - content, session, seed, answers, ui: read access to the state; persistUi() stores ui (selection, read flags)
 * - getNotes(), setNotes(text): notepad, kept on this PC only
 * - locked(): true outside a running part (answers are no longer accepted)
 * - lateArrived(), onLateMessage(), mountNotice(el): late message of part 1 (announcement, notice in the lower right corner)
 * - setAnswer(item, field, value): saves locally at once and queues the upload
 * - remaining(), warnMs(): remaining time of the running part and the warning threshold in ms
 * - saveState(): text for the save line ("Gespeichert …", retry, offline mode)
 * - canFinish(part), finishPart(part): finishing a part early (all answered; part 1 after the late message)
 */
const ctx = {
  get content() { return S.content; },
  get session() { return S.session; },
  get seed() { return S.session.seed >>> 0; },
  get answers() { return S.answers; },
  get ui() { return S.ui; },
  persistUi() { persist('ui'); },
  /** Notepad: local only (IndexedDB key "notes"), cleared with the session by "Neu starten". */
  getNotes() { return S.notes; },
  setNotes(text) {
    S.notes = text;
    clearTimeout(notesTimer);
    notesTimer = setTimeout(() => store.setKv('notes', S.notes).catch(() => {}), 400);
  },
  locked() {
    const p = currentPart();
    return !p || now() >= S.parts[p].endsAt;
  },
  lateArrived() {
    return !!(S.parts['1']?.lateAt && now() >= S.parts['1'].lateAt);
  },
  onLateMessage() {
    announce(t('newMessageToast'));
  },
  /** Announces a text through the polite live region (tutorial steps). */
  announce: (text) => announce(text),
  /** Places a notice (late message) in the lower right corner; it is removed on the next phase. */
  mountNotice(el) {
    $('#notices').replaceChildren(el);
  },
  /** Remaining time of the running part in ms (null outside a part). */
  remaining() {
    const p = currentPart();
    return p ? S.parts[p].endsAt - now() : null;
  },
  warnMs: () => warnMs(),
  /** Save state for the line in "Ihre Einordnung". */
  saveState() {
    const st = sync.syncState();
    if (isOffline()) return st.lastLocal ? { kind: 'local', text: t('savedLocal', { time: formatTime(st.lastLocal) }) } : { kind: 'none', text: '' };
    if (st.retrying || (!st.online && st.pending > 0)) return { kind: 'retry', text: t('pk.saveRetry') };
    if (st.pending > 0) return { kind: 'none', text: t('pending', { n: st.pending }) };
    if (st.lastSaved) return { kind: 'saved', text: t('saved', { time: formatTime(st.lastSaved) }) };
    return { kind: 'none', text: '' };
  },
  /** May the participant finish the part early? All fields answered; part 1 only after the late message. */
  canFinish(part) {
    if (currentPart() !== part || ctx.locked()) return false;
    if (part === '1' && !ctx.lateArrived()) return false;
    // audit without time limit: a part ends only by finishing it, so open fields are allowed
    if (isUntimed()) return true;
    return Object.entries(answerFields()).filter(([item]) => partOf(item) === part)
      .every(([item, fs]) => fs.every((f) => {
        const v = S.answers[item]?.[f];
        return v !== null && v !== undefined && v !== '' && !(Array.isArray(v) && v.length === 0);
      }));
  },
  async finishPart(part) {
    if (!ctx.canFinish(part)) return;
    const at = Math.round(now());
    S.parts[part] = { ...S.parts[part], endsAt: at, finishedEarly: true };
    await persist('parts');
    if (!isOffline()) {
      await store.enqueue({ type: 'finish', part, clientTs: at, token: S.session.token });
      sync.kick(0);
    }
    tick();
  },
  async setAnswer(item, field, value) {
    if (ctx.locked()) return;
    const ts = Math.round(now());
    (S.answers[item] ||= {})[field] = value;
    await store.saveAnswer(item, field, value, ts, isOffline() ? null : S.session.token);
    sync.noteLocalSave(Date.now());
    if (!isOffline()) sync.kick(0);
    S.view?.onAnswer();
  },
};

async function startPart(part, at) {
  if (S.parts[part]) return;
  const start = Math.round(Math.min(at, now()));
  // audit without time limit: the part runs until "Teil n abschließen" sets its end
  const dur = isUntimed() ? Number.POSITIVE_INFINITY : S.session.windows[part] * 1000;
  S.parts[part] = { startedAt: start, endsAt: start + dur, lateAt: part === '1' ? start + S.session.lateOffset * 1000 : null, local: true };
  await persist('parts');
  if (isOffline()) return;
  await store.enqueue({ type: 'start', part, clientTs: start, token: S.session.token });
  sync.kick(0);
}

function computePhase() {
  if (S.flags.finished) return { key: 'done' };
  const n = now();
  for (let i = 0; i < PARTS.length; i++) {
    const part = PARTS[i];
    const p = S.parts[part];
    if (!p) {
      let autoAt;
      if (i === 0) {
        // Part 1 starts only after the supervisor has started the run.
        if (!S.runSeenAt) return { key: `brief-${part}`, part, waiting: true, autoAt: null };
        autoAt = S.runSeenAt + BRIEF_MAX_MS;
      } else {
        autoAt = S.parts[PARTS[i - 1]].endsAt + BRIEF_MAX_MS;
      }
      // audit without time limit: parts start only by the button
      if (isUntimed()) autoAt = null;
      const clicked = S.ui.startClicked?.[part];
      if (clicked || (autoAt !== null && n >= autoAt)) return { key: `start-${part}`, part, at: clicked ? Math.min(clicked, autoAt ?? clicked) : autoAt };
      return { key: `brief-${part}`, part, waiting: false, autoAt };
    }
    if (n < p.endsAt) return { key: `part-${part}`, part, endsAt: p.endsAt };
  }
  return { key: 'done' };
}

function briefState() {
  const ph = computePhase();
  return { waiting: !!ph.waiting, autoAt: ph.autoAt ?? null };
}

function render(phase) {
  S.phaseKey = phase.key;
  S.view?.destroy?.();
  const root = clear(main());
  clearBanner();
  $('#notices').replaceChildren();
  if (S.sessionInvalid) showBanner(t('errorSession'), 'error');
  document.body.dataset.phase = phase.key.split('-')[0];
  if (phase.key.startsWith('brief-')) {
    S.view = renderBrief(root, ctx, phase.part, {
      state: briefState,
      now,
      onStart: async () => {
        if (briefState().waiting) return;
        S.ui.startClicked = { ...(S.ui.startClicked || {}), [phase.part]: Math.round(now()) };
        await persist('ui');
        tick();
      },
    });
  } else if (phase.key === 'part-1') S.view = renderPostkorb(root, ctx);
  else if (phase.key === 'part-2') S.view = renderAntrag(root, ctx);
  else if (phase.key === 'part-3') S.view = renderVergleich(root, ctx);
  else if (phase.key === 'done') {
    S.view = renderDone(root, { onRestart: restart, offline: isOffline() });
    $('#time-stat').hidden = true;
    finish();
  }
  setHeader(phase);
  root.focus({ preventScroll: true });
}

let ticking = false;
async function tick() {
  if (ticking || !S.session || !S.content) return;
  ticking = true;
  try {
    let phase = computePhase();
    if (phase.key.startsWith('start-')) {
      await startPart(phase.part, phase.at);
      phase = computePhase();
    }
    if (phase.key !== S.phaseKey) render(phase);
    else S.view?.tick();
    // countdown and warnings
    const cd = $('#countdown');
    if (phase.key.startsWith('part-') && isUntimed()) {
      // audit without time limit: no remaining time, no warnings
      const label = t('untimedLabel', { part: phase.part });
      const value = t('untimedValue');
      if (cd.textContent !== value) cd.textContent = value;
      if (cd.getAttribute('aria-label') !== label) {
        cd.setAttribute('aria-label', label);
        $('#countdown-label').textContent = label;
      }
      $('#time-stat').hidden = false;
      $('#time-stat').classList.remove('is-low');
    } else if (phase.key.startsWith('part-')) {
      const left = phase.endsAt - now();
      const part = phase.part;
      cd.textContent = formatClock(left);
      const label = t('timeLabel', { part });
      if (cd.getAttribute('aria-label') !== label) {
        cd.setAttribute('aria-label', label);
        $('#countdown-label').textContent = label;
      }
      $('#time-stat').hidden = false;
      const warn = warnMs();
      $('#time-stat').classList.toggle('is-low', left <= warn);
      // Part 1 shows its own warning field (announced once); the other parts a banner.
      const own = !!S.view?.hasOwnWarning;
      if (left <= 30000 && !S.warned[`${part}30`]) {
        S.warned[`${part}30`] = true;
        S.warned[`${part}120`] = true;
        const msg = t('timeLeftWarningShort', { part });
        if (!own) showBanner(msg, 'time');
        announce(msg);
      } else if (left <= warn && !S.warned[`${part}120`]) {
        S.warned[`${part}120`] = true;
        const msg = t('timeLeftWarning', { time: String(Math.round(warn / 60000)), part });
        if (!own) {
          showBanner(msg, 'time');
          announce(msg);
        }
      }
    } else {
      $('#time-stat').hidden = true;
    }
  } finally {
    ticking = false;
  }
}

async function finish() {
  if (S.finishing) return;
  S.finishing = true;
  try {
    if (!S.flags.finished) {
      S.flags.finished = true;
      await persist('flags');
    }
    if (S.flags.serverFinished && !S.flags.hash && !isOffline()) {
      // finished on another PC; nothing left to do here
      S.view?.setSaved?.();
      return;
    }
    const answers = S.answers;
    const hash = S.flags.hash || (await answerHash(hashFields(), answers));
    // hand-evaluation code (shown for the supervisor and printed in the PDF)
    let handCode = '';
    try {
      handCode = encodeHandCode(S.session.variant, String(S.session.code), answers);
    } catch (e) {
      console.warn('handcode', e);
    }
    S.view?.setHandCode?.(handCode);
    if (!S.flags.submitQueued) {
      S.flags.hash = hash;
      S.flags.submitQueued = true;
      await persist('flags');
      if (!isOffline()) {
        await store.enqueue({ type: 'submit', hash, token: S.session.token });
        sync.kick(0);
      }
    }
    if (!S.flags.pdfDone) {
      const bytes = await buildPdf({ content: S.content, session: S.session, parts: S.parts, answers: S.answers, hash, handCode });
      const name = pdfFileName(S.session);
      downloadPdf(bytes, name);
      S.flags.pdfDone = true;
      await persist('flags');
      if (!isOffline()) {
        await store.enqueue({ type: 'pdf', bytes, name, token: S.session.token });
        sync.kick(0);
      }
    }
    S.view?.setSaved?.();
  } catch (e) {
    console.error(e);
  }
}

// ------------------------------------------------------------- heartbeat

let beatTimer = null;
async function heartbeat() {
  beatTimer = 'running'; // guards against a second heartbeat chain
  // No server contact in offline mode, at the login page or after the exercise
  // (remaining uploads are handled by the queue with its own backoff).
  if (!S.session || isOffline() || S.flags.finished) {
    beatTimer = null;
    return;
  }
  try {
    const q = sync.syncState().pending;
    const r = await api('GET', `/api/run-status?q=${q}&p=${encodeURIComponent((S.phaseKey || '').split('-').pop() || '')}`);
    sync.markOnline(true);
    if (r.status !== S.runStatus) S.runStatus = r.status;
    if (r.status === 'laeuft' && !S.runSeenAt) {
      S.runSeenAt = now();
      await persist('runSeenAt');
    }
    if (q > 0) sync.kick(0);
  } catch (e) {
    if (e.status === 0) sync.markOnline(false);
    if (e.status === 401 && !S.flags.finished && !S.sessionInvalid) {
      S.sessionInvalid = true;
      showBanner(t('errorSession'), 'error');
    }
  }
  // 3 s only while waiting for the supervisor to start the run; 60 s for an invalid session.
  let interval = 10000;
  if (S.phaseKey === 'brief-1' && !S.runSeenAt) interval = 3000;
  if (S.sessionInvalid) interval = 60000;
  beatTimer = setTimeout(heartbeat, interval);
}

let tickTimer = null;
function startLoops() {
  sync.setCurrentToken(S.session?.token || null);
  if (!tickTimer) tickTimer = setInterval(tick, 250);
  if (!beatTimer && !isOffline()) heartbeat();
  sync.kick(0);
  S.phaseKey = null;
  tick();
}

/** Back to the login page for the next candidate. Pending uploads stay in the queue. */
async function restart() {
  S.view?.destroy?.();
  await store.resetSession();
  $('#notices').replaceChildren();
  Object.assign(S, {
    session: null, content: null, parts: {}, answers: {}, runStatus: null, runSeenAt: null,
    ui: {}, flags: {}, phaseKey: null, view: null, warned: {}, sessionInvalid: false, finishing: false, notes: '',
  });
  setToken(null);
  sync.setCurrentToken(null);
  clearBanner();
  renderSyncStatus(sync.syncState());
  prefetchOfflineContent();
  showLogin();
}

function warnMs() {
  const s = S.session?.warnAt;
  return (typeof s === 'number' && s > 0 ? s : WARN_DEFAULT_S) * 1000;
}

function isOffline() {
  return !!S.session?.offline;
}

/** Audit run of the offline mode: no time limit, parts end only by "Teil n abschließen". */
function isUntimed() {
  return !!S.session?.untimed;
}

/** Late message of the untimed audit run: seconds after the start of part 1. */
const AUDIT_LATE_S = 10;

/** Keep the public content of all variants on this PC for the offline emergency mode. */
async function prefetchOfflineContent() {
  try {
    const r = await api('GET', '/api/offline-content', undefined, { timeout: 15000 });
    if (r && r.variants && Object.keys(r.variants).length > 0) {
      await store.setKv('offlineContent', { variants: r.variants, windows: r.windows, warnAt: r.warnAt, runs: r.runs, fetchedAt: Date.now() });
    }
  } catch {
    // offline or not allowed: keep what is stored
  }
}

/** Start an offline session (ID 999) without any backend contact. */
async function startOffline({ code, runId, variant, extPct }) {
  const stored = await store.getKv('offlineContent');
  const content = stored?.variants?.[variant];
  if (!content) return { ok: false, message: t('offlineNoContent') };
  await store.resetSession();
  const scale = typeof window.__VFA_TIME_SCALE === 'number' ? window.__VFA_TIME_SCALE : 1;
  const base = stored.windows || BASE_WINDOWS;
  const untimed = runId === 'audit';
  const ext = untimed ? 0 : extPct;
  const dur = (p) => Math.max(1, Math.ceil((base[p] || BASE_WINDOWS[p]) * scale * (100 + ext) / 100));
  const nowTs = Date.now();
  const dt = new Date(nowTs);
  const pad = (n) => String(n).padStart(2, '0');
  S.session = {
    offline: true,
    code,
    variant,
    run: {
      id: runId,
      date: `${pad(dt.getDate())}.${pad(dt.getMonth() + 1)}.${dt.getFullYear()}`,
      isoDate: `${dt.getFullYear()}-${pad(dt.getMonth() + 1)}-${pad(dt.getDate())}`,
      time: `${pad(dt.getHours())}:${pad(dt.getMinutes())}`,
      rehearsal: false,
    },
    untimed,
    windows: { 1: dur(1), 2: dur(2), 3: dur(3) },
    lateOffset: untimed ? AUDIT_LATE_S : Math.floor(dur(1) / 2),
    warnAt: stored.warnAt || WARN_DEFAULT_S,
    seed: fnv1a(`offline|${code}|${variant}`),
  };
  S.content = content;
  S.parts = {};
  S.answers = {};
  S.ui = {};
  S.flags = {};
  S.notes = '';
  S.runSeenAt = nowTs; // no supervisor start needed offline
  setToken(null);
  await persist('session');
  await store.setKv('content', content);
  await persist('runSeenAt');
  renderSyncStatus(sync.syncState());
  return { ok: true };
}

// ------------------------------------------------------------------ login

function showLogin(notice) {
  S.phaseKey = 'login';
  document.body.dataset.phase = 'login';
  setHeader(null);
  $('#time-stat').hidden = true;
  const root = clear(main());
  renderLogin(root, {
    notice,
    offlineId: OFFLINE_ID,
    onOffline: async () => {
      const stored = await store.getKv('offlineContent').catch(() => null);
      renderOfflineSetup(clear(main()), {
        runs: Array.isArray(stored?.runs) && stored.runs.length ? stored.runs : null,
        onCancel: () => showLogin(),
        onStart: async (opts) => {
          const r = await startOffline(opts);
          if (r.ok) startLoops();
          return r;
        },
      });
    },
    onSubmit: async (id) => {
      try {
        await syncClock(3);
        const r = await api('POST', '/api/session', { id }, { timeout: SLOW_TIMEOUT_MS });
        const prev = await store.getKv('session');
        setToken(r.token);
        const { parts, ...info } = r;
        if (!prev || prev.code !== id || prev.offline) {
          // a different person on this PC: start from scratch (pending uploads stay queued)
          await store.resetSession();
          S.answers = {};
          S.ui = {};
          S.flags = {};
          S.runSeenAt = null;
          S.parts = {};
          S.notes = '';
        } else {
          // same ID again (seat reset): keep local answers and the upload queue
          await loadLocal();
        }
        S.session = info;
        S.parts = { ...S.parts, ...(parts || {}) };
        await persist('session');
        await persist('parts');
        S.content = await withRetry(() => api('GET', '/api/content', undefined, { timeout: SLOW_TIMEOUT_MS }));
        await store.setKv('content', S.content);
        await applyState(await withRetry(() => api('GET', '/api/state', undefined, { timeout: SLOW_TIMEOUT_MS })));
        return { ok: true, info: t('loginOk', { run: info.run.id, date: info.run.date, time: info.run.time, variant: info.variant }) };
      } catch (e) {
        return { ok: false, message: e.status === 0 ? t(e.code === 'network' && navigator.onLine !== false ? 'loginSlow' : 'loginOffline') : e.message };
      }
    },
    onContinue: () => {
      setHeader({ key: 'brief-1', part: '1' });
      startLoops();
    },
  });
}

// ------------------------------------------------------------------- boot

async function boot() {
  initShell();
  renderLegal();
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch((e) => console.warn('sw', e));
  }
  try {
    await loadLocal();
  } catch (e) {
    console.error(e);
    renderError(clear(main()), t('errorGeneric'));
    return;
  }
  prefetchOfflineContent();
  if (S.session?.offline && S.content) {
    // offline emergency session survives a reload without any server contact
    startLoops();
    return;
  }
  if (!S.session || !S.session.token) {
    showLogin();
    return;
  }
  setToken(S.session.token);
  try {
    await syncClock(2);
    await applyState(await withRetry(() => api('GET', '/api/state', undefined, { timeout: SLOW_TIMEOUT_MS })));
    if (!S.content) {
      S.content = await withRetry(() => api('GET', '/api/content', undefined, { timeout: SLOW_TIMEOUT_MS }));
      await store.setKv('content', S.content);
    }
  } catch (e) {
    if (e.status === 401 && !S.flags.finished) {
      // seat was reset or the run is over: log in again (local answers are kept for the same ID)
      S.session = null;
      showLogin(t('errorSession'));
      return;
    }
    if (e.status === 0) sync.markOnline(false);
  }
  if (!S.content) {
    renderError(clear(main()), t('errorContent'));
    return;
  }
  startLoops();
}

boot();

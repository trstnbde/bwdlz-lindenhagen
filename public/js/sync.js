// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Upload queue with exponential backoff (max. 10 s). No reliance on Background Sync.

import { api } from './api.js';
import { queueAll, queueDelete, queueCount } from './db.js';

const listeners = new Set();
const state = { online: navigator.onLine, pending: 0, lastSaved: null, lastLocal: null, retrying: false };
const MIN_BACKOFF = 500;
const MAX_BACKOFF = 10000;
let timer = null;
let running = false;
let backoff = MIN_BACKOFF;
/** No request before this time (ms) while backing off. */
let blockedUntil = 0;
let fatalHandler = null;
const handlers = {};

let currentToken = null;

/** Token of the session currently shown on this PC (null in offline mode / at login). */
export function setCurrentToken(t) {
  currentToken = t;
}

export function onStatus(fn) {
  listeners.add(fn);
  fn(state);
}

function emit() {
  for (const fn of listeners) fn(state);
}

export function syncState() {
  return state;
}

export function setFatalHandler(fn) {
  fatalHandler = fn;
}

/** Register a handler for non-answer jobs: async (job) => true when done. */
export function registerJob(type, fn) {
  handlers[type] = fn;
}

export function markOnline(online) {
  if (state.online !== online) {
    state.online = online;
    emit();
  }
}

export function noteLocalSave(ts) {
  state.lastLocal = ts;
  emit();
}

export function kick(delay = 0) {
  const wait = Math.max(delay, blockedUntil - Date.now());
  if (timer) clearTimeout(timer);
  timer = setTimeout(run, Math.max(0, wait));
}

async function run() {
  timer = null;
  if (running) return;
  running = true;
  let again = false;
  let deferred = false;
  try {
    const jobs = await queueAll();
    state.pending = jobs.filter((j) => j.type === 'answer').length;
    emit();
    if (jobs.length === 0) {
      backoff = MIN_BACKOFF;
      return;
    }
    // Strict queue order: consecutive answers are sent as one batch, other jobs
    // (part start, part finish, submit, pdf) one by one. A part start is therefore always
    // acknowledged before the answers of that part are sent.
    let batch = [];
    const flushBatch = async () => {
      if (batch.length === 0) return;
      // Every job carries the token of the session it belongs to (survives "Neu starten").
      let res;
      try {
        res = await api('POST', '/api/answers', batch.map((a) => ({ item: a.item, field: a.field, value: a.value, clientTs: a.clientTs })), { token: batch[0].token });
      } catch (e) {
        // A finished session whose token has expired can never be delivered; drop it
        // so it does not block newer jobs (its answers are in that candidate's PDF).
        if ((e.status === 401 || e.status === 403) && batch[0].token !== currentToken) {
          console.warn('dropping answers of an expired earlier session', batch.length);
          await queueDelete(batch.map((a) => a.qid));
          batch = [];
          return;
        }
        throw e;
      }
      // accepted and rejected entries are both final
      await queueDelete(batch.map((a) => a.qid));
      state.lastSaved = Date.now();
      if (res.rejected?.length) console.warn('rejected answers', res.rejected);
      batch = [];
    };
    for (const job of jobs) {
      if (job.type === 'answer') {
        if (batch.length > 0 && batch[0].token !== job.token) await flushBatch();
        batch.push(job);
        if (batch.length >= 300) await flushBatch();
        continue;
      }
      await flushBatch();
      const fn = handlers[job.type];
      if (!fn) {
        await queueDelete([job.qid]);
        continue;
      }
      const done = await fn(job);
      if (done) await queueDelete([job.qid]);
      else {
        // The server said "not yet" (e.g. 409). Retry later with growing delay –
        // never immediately, otherwise the PC hammers the server.
        deferred = true;
        break;
      }
    }
    if (!deferred) await flushBatch();
    state.retrying = false;
    markOnline(true);
    if (deferred) {
      backoff = Math.min(Math.max(backoff, 1000) * 2, MAX_BACKOFF);
      again = true;
    } else {
      backoff = MIN_BACKOFF;
      const left = await queueCount();
      if (left > 0) again = true;
    }
    state.pending = (await queueAll()).filter((j) => j.type === 'answer').length;
    emit();
  } catch (e) {
    state.retrying = true;
    emit();
    if (e.status === 401 && fatalHandler) fatalHandler(e);
    if (e.status === 0 || e.status >= 500 || e.status === 429) markOnline(e.status !== 0 ? state.online : false);
    again = true;
    backoff = Math.min(Math.max(backoff, 1000) * 2, MAX_BACKOFF);
  } finally {
    running = false;
  }
  if (again) {
    // While waiting after an error or a deferred job, further kicks (new answers,
    // heartbeat, "online") must not trigger requests earlier than planned.
    blockedUntil = backoff > MIN_BACKOFF ? Date.now() + backoff : 0;
    kick(backoff);
  } else {
    blockedUntil = 0;
  }
}

/** Wait until the queue is empty or the timeout passes. */
export async function flush(timeoutMs = 15000) {
  const end = Date.now() + timeoutMs;
  while (Date.now() < end) {
    if ((await queueCount()) === 0) return true;
    kick(0);
    await new Promise((r) => setTimeout(r, 400));
  }
  return (await queueCount()) === 0;
}

window.addEventListener('online', () => {
  markOnline(true);
  backoff = MIN_BACKOFF;
  blockedUntil = 0;
  kick(0);
});
window.addEventListener('offline', () => markOnline(false));

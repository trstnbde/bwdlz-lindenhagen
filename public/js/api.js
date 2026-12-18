// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// API client and server clock. The server is the time source.

let token = null;
let offsetMs = 0; // serverTime - Date.now()

export function setToken(t) {
  token = t;
}

export function setOffset(ms) {
  offsetMs = ms;
}

export function getOffset() {
  return offsetMs;
}

/** Current server time in ms (estimated). */
export function now() {
  return Date.now() + offsetMs;
}

export class ApiError extends Error {
  constructor(status, code, message) {
    super(message || code);
    this.status = status;
    this.code = code;
  }
}

/** Network failures (no response) are reported as status 0. */
export async function api(method, path, body, { timeout = 8000, form = null, token: tokenOverride = null } = {}) {
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), timeout);
  const headers = { Accept: 'application/json' };
  const useToken = tokenOverride || token;
  if (useToken) headers['X-Exam-Token'] = useToken;
  let payload;
  if (form) payload = form;
  else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }
  const sentAt = Date.now();
  let res;
  try {
    res = await fetch(path, { method, headers, body: payload, cache: 'no-store', credentials: 'same-origin', signal: ctrl.signal });
  } catch (e) {
    throw new ApiError(0, 'network', e?.message);
  } finally {
    clearTimeout(timer);
  }
  let data = null;
  try {
    data = await res.json();
  } catch {
    data = null;
  }
  if (data && typeof data.serverTime === 'number') {
    // Keep the offset fresh; use the midpoint of the round trip.
    const rtt = Date.now() - sentAt;
    if (rtt < 2000) offsetMs = data.serverTime - (sentAt + rtt / 2);
  }
  if (!res.ok) throw new ApiError(res.status, data?.error || 'http', data?.message);
  return data;
}

/** Measure server clock offset (several samples, lowest RTT wins). */
export async function syncClock(samples = 3) {
  let best = null;
  for (let i = 0; i < samples; i++) {
    const t0 = Date.now();
    try {
      const r = await api('GET', '/api/time');
      const rtt = Date.now() - t0;
      if (!best || rtt < best.rtt) best = { rtt, offset: r.serverTime - (t0 + rtt / 2) };
    } catch {
      break;
    }
  }
  if (best) offsetMs = best.offset;
  return best;
}

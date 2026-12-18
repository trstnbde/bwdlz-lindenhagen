// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Canonical JSON of the answers and SHA-256, identical to app/src/Domain/AnswerHash.php.

export function normalize(v) {
  if (v === null || v === undefined || v === '') return null;
  if (Array.isArray(v)) {
    const list = [...new Set(v.map((x) => String(x)))];
    list.sort(byteCompare);
    return list.length === 0 ? null : list;
  }
  return String(v);
}

/** Compare strings by UTF-8 byte order (equals PHP sort with SORT_STRING). */
export function byteCompare(a, b) {
  const ea = new TextEncoder().encode(a);
  const eb = new TextEncoder().encode(b);
  const n = Math.min(ea.length, eb.length);
  for (let i = 0; i < n; i++) {
    if (ea[i] !== eb[i]) return ea[i] - eb[i];
  }
  return ea.length - eb.length;
}

function encode(v) {
  if (Array.isArray(v)) return '[' + v.map(encode).join(',') + ']';
  if (v !== null && typeof v === 'object') {
    return '{' + Object.keys(v).map((k) => JSON.stringify(k) + ':' + encode(v[k])).join(',') + '}';
  }
  return JSON.stringify(v);
}

/**
 * @param {Record<string, string[]>} fields canonical item => field names
 * @param {Record<string, Record<string, any>>} answers item => field => value
 */
export function canonicalJson(fields, answers) {
  const items = Object.keys(fields).sort(byteCompare);
  const out = {};
  for (const item of items) {
    const names = [...fields[item]].sort(byteCompare);
    const obj = {};
    for (const f of names) obj[f] = normalize(answers?.[item]?.[f]);
    out[item] = obj;
  }
  return encode(out);
}

export async function sha256Hex(text) {
  const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
  return [...new Uint8Array(buf)].map((b) => b.toString(16).padStart(2, '0')).join('');
}

export async function answerHash(fields, answers) {
  return sha256Hex(canonicalJson(fields, answers));
}

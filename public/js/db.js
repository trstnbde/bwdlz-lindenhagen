// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// IndexedDB persistence (vendored idb). Every answer is written here first.

import { openDB } from '../lib/idb/idb.js';

const DB_NAME = 'vfa-uebung';
const DB_VERSION = 1;
let dbp = null;

function db() {
  if (!dbp) {
    dbp = openDB(DB_NAME, DB_VERSION, {
      upgrade(d) {
        d.createObjectStore('kv');
        d.createObjectStore('answers');
        d.createObjectStore('queue', { keyPath: 'qid', autoIncrement: true });
      },
    });
  }
  return dbp;
}

export async function getKv(key) {
  return (await db()).get('kv', key);
}

export async function setKv(key, value) {
  return (await db()).put('kv', value, key);
}

export async function delKv(key) {
  return (await db()).delete('kv', key);
}

/** @returns {Promise<Record<string, Record<string, {value:any, clientTs:number}>>>} */
export async function allAnswers() {
  const d = await db();
  const tx = d.transaction('answers');
  const out = {};
  let cursor = await tx.store.openCursor();
  while (cursor) {
    const a = cursor.value;
    (out[a.item] ||= {})[a.field] = { value: a.value, clientTs: a.clientTs };
    cursor = await cursor.continue();
  }
  return out;
}

/** Store answer locally and enqueue it for upload, atomically. */
export async function saveAnswer(item, field, value, clientTs, token = null) {
  const d = await db();
  const tx = d.transaction(['answers', 'queue'], 'readwrite');
  const key = `${item}|${field}`;
  const existing = await tx.objectStore('answers').get(key);
  if (!existing || existing.clientTs <= clientTs) {
    await tx.objectStore('answers').put({ item, field, value, clientTs }, key);
  }
  // Offline emergency mode (no token): answers stay local only.
  if (token) await tx.objectStore('queue').add({ type: 'answer', item, field, value, clientTs, token });
  await tx.done;
}

/** Merge server answers (e.g. after a seat change) without overwriting newer local ones. */
export async function mergeServerAnswers(list) {
  const d = await db();
  const tx = d.transaction('answers', 'readwrite');
  for (const a of list) {
    const key = `${a.item}|${a.field}`;
    const existing = await tx.store.get(key);
    if (!existing || existing.clientTs < a.clientTs) {
      await tx.store.put({ item: a.item, field: a.field, value: a.value, clientTs: a.clientTs }, key);
    }
  }
  await tx.done;
}

export async function enqueue(job) {
  return (await db()).add('queue', job);
}

export async function queueAll() {
  return (await db()).getAll('queue');
}

export async function queueDelete(qids) {
  const d = await db();
  const tx = d.transaction('queue', 'readwrite');
  for (const q of qids) await tx.store.delete(q);
  await tx.done;
}

export async function queueCount() {
  return (await db()).count('queue');
}

/** Keys that survive a restart for the next candidate. */
const KEEP_KV = ['legal', 'offlineContent'];

/**
 * Prepare the PC for the next candidate: remove the session and local answers,
 * but keep the upload queue (jobs carry their own token) and the offline content.
 */
export async function resetSession() {
  const d = await db();
  const tx = d.transaction(['kv', 'answers'], 'readwrite');
  const kv = tx.objectStore('kv');
  for (const key of await kv.getAllKeys()) {
    if (!KEEP_KV.includes(key)) await kv.delete(key);
  }
  await tx.objectStore('answers').clear();
  await tx.done;
}

/** Wipe everything (new login on this PC). */
export async function resetAll() {
  const d = await db();
  const tx = d.transaction(['kv', 'answers', 'queue'], 'readwrite');
  await Promise.all([tx.objectStore('kv').clear(), tx.objectStore('answers').clear(), tx.objectStore('queue').clear()]);
  await tx.done;
}

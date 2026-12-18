// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Deterministic shuffle, identical to app/src/Domain/SeededShuffle.php.

/** FNV-1a 32-bit over the UTF-8 bytes of s. */
export function fnv1a(s) {
  const bytes = new TextEncoder().encode(s);
  let h = 0x811c9dc5;
  for (const b of bytes) {
    h ^= b;
    h = Math.imul(h, 0x01000193);
  }
  return h >>> 0;
}

export function subSeed(seed, label) {
  return (seed ^ fnv1a(label)) >>> 0;
}

/** mulberry32, returns unsigned 32-bit integers. */
export function mulberry32(seed) {
  let a = seed >>> 0;
  return function next() {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = ((t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t) >>> 0;
    return (t ^ (t >>> 14)) >>> 0;
  };
}

/** Fisher-Yates with mulberry32; returns a new array. */
export function shuffle(items, seed) {
  const out = items.slice();
  const next = mulberry32(seed);
  for (let i = out.length - 1; i > 0; i--) {
    const j = Math.floor((next() / 4294967296) * (i + 1));
    [out[i], out[j]] = [out[j], out[i]];
  }
  return out;
}

/** Shuffle a named list for a participant. */
export function shuffleFor(items, seed, label) {
  return shuffle(items, subSeed(seed, label));
}

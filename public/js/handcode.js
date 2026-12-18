// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Hand-evaluation code: all answers of one participant as a short alphanumeric code with a
// checksum. Mirrors app/src/Domain/HandCode.php (shared test vectors in e2e/unit/vectors.mjs).
//
// Packing: one mixed-radix number. Header: version (radix 4), variant (radix 3), ID (radix 1000).
// Then every answer field in canonical order (hashFields): single choice = index + 1 in the fixed
// value list (0 = no answer), multiple choice = bit mask. The payload is written as a fixed number
// of big-endian bytes, CRC-16/CCITT-FALSE is computed over these bytes and appended as the last
// digit (radix 65536). The result is written in base 57 (no 0 O o 1 l I) with a fixed length.

import { hashFields, isMulti, codeValues } from './schema.js';

export const HANDCODE_VERSION = 1;
export const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
const VARIANTS = ['A', 'B', 'C'];

/** Radix list of the payload (header + fields) with the value lists per field. */
function layout() {
  const fields = [];
  for (const [item, names] of Object.entries(hashFields())) {
    for (const field of names) {
      const values = codeValues(item, field);
      const multi = isMulti(item, field);
      fields.push({ item, field, values, multi, radix: multi ? 2 ** values.length : values.length + 1 });
    }
  }
  return fields;
}

function payloadRadices() {
  return [4n, 3n, 1000n, ...layout().map((f) => BigInt(f.radix))];
}

function product(list) {
  return list.reduce((a, b) => a * b, 1n);
}

function byteLength(max) {
  let n = 0;
  for (let x = max - 1n; x > 0n; x >>= 8n) n++;
  return Math.max(1, n);
}

/** Length of the code in characters (without group separators). */
export function codeLength() {
  const max = product(payloadRadices()) * 65536n;
  let n = 0;
  for (let x = max - 1n; x > 0n; x /= 57n) n++;
  return n;
}

function toBytes(n, len) {
  const out = new Array(len).fill(0);
  for (let i = len - 1; i >= 0; i--) {
    out[i] = Number(n & 255n);
    n >>= 8n;
  }
  return out;
}

export function crc16(bytes) {
  let crc = 0xffff;
  for (const b of bytes) {
    crc ^= b << 8;
    for (let i = 0; i < 8; i++) crc = crc & 0x8000 ? ((crc << 1) ^ 0x1021) & 0xffff : (crc << 1) & 0xffff;
  }
  return crc;
}

function digitOf(item, f, value) {
  if (f.multi) {
    const list = Array.isArray(value) ? value : (typeof value === 'string' && value !== '' ? [value] : []);
    let mask = 0;
    for (const v of list) {
      const i = f.values.indexOf(String(v));
      if (i >= 0) mask |= 1 << i;
    }
    return mask;
  }
  const v = Array.isArray(value) ? (value.length === 1 ? value[0] : null) : value;
  const i = v === null || v === undefined ? -1 : f.values.indexOf(String(v));
  return i + 1;
}

/** Group the code in blocks of five characters. */
export function formatCode(code) {
  return code.match(/.{1,5}/g).join('-');
}

/**
 * @param {string} variant A, B or C
 * @param {string} code three-digit ID
 * @param {object} answers item => field => value
 * @returns {string} grouped code, e.g. "Ab3xK-…"
 */
export function encodeHandCode(variant, code, answers) {
  const vi = VARIANTS.indexOf(variant);
  const id = Number(code);
  if (vi < 0 || !/^\d{3}$/.test(String(code))) throw new Error('handcode: invalid variant or ID');
  const fields = layout();
  const digits = [BigInt(HANDCODE_VERSION), BigInt(vi), BigInt(id),
    ...fields.map((f) => BigInt(digitOf(f.item, f, answers?.[f.item]?.[f.field] ?? null)))];
  const radices = payloadRadices();
  let n = 0n;
  digits.forEach((d, i) => { n = n * radices[i] + d; });
  const crc = crc16(toBytes(n, byteLength(product(radices))));
  let t = n * 65536n + BigInt(crc);
  const len = codeLength();
  let s = '';
  for (let i = 0; i < len; i++) {
    s = ALPHABET[Number(t % 57n)] + s;
    t /= 57n;
  }
  return formatCode(s);
}

/**
 * Decodes a code (separators and spaces are ignored, case matters).
 * @returns {{variant: string, code: string, answers: object}}
 * @throws {Error} message 'format' | 'checksum'
 */
export function decodeHandCode(text) {
  const s = String(text).replace(/[\s-]/g, '');
  const len = codeLength();
  if (s.length !== len) throw new Error('format');
  let t = 0n;
  for (const ch of s) {
    const i = ALPHABET.indexOf(ch);
    if (i < 0) throw new Error('format');
    t = t * 57n + BigInt(i);
  }
  const radices = payloadRadices();
  const max = product(radices);
  const crc = Number(t % 65536n);
  let n = t / 65536n;
  if (n >= max || crc16(toBytes(n, byteLength(max))) !== crc) throw new Error('checksum');
  const digits = [];
  for (let i = radices.length - 1; i >= 0; i--) {
    digits.unshift(Number(n % radices[i]));
    n /= radices[i];
  }
  if (digits[0] !== HANDCODE_VERSION) throw new Error('format');
  const answers = {};
  layout().forEach((f, i) => {
    const d = digits[i + 3];
    let value = null;
    if (f.multi) {
      const list = f.values.filter((_, k) => d & (1 << k));
      value = list.length ? list : null;
    } else if (d > 0) value = f.values[d - 1];
    if (value !== null) (answers[f.item] ||= {})[f.field] = value;
  });
  return { variant: VARIANTS[digits[1]], code: String(digits[2]).padStart(3, '0'), answers };
}

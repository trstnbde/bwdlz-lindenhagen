// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Calculator logic: in order like a desk calculator, decimal comma, at most 14 digits, error on division by 0.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createCalc, MAX_DIGITS } from '../../public/js/calculator.js';

const run = (keys) => {
  const c = createCalc();
  for (const k of keys) {
    if (/^[0-9]$/.test(k)) c.digit(k);
    else if (k === ',') c.comma();
    else if (k === '=') c.equals();
    else if (k === 'C') c.clear();
    else if (k === '<') c.back();
    else c.op(k);
  }
  return c;
};

test('basic arithmetic with two decimals', () => {
  assert.equal(run(['1', '2', ',', '5', '*', '4', '=']).display(), '50,00');
  assert.equal(run(['1', '0', '-', '2', ',', '5', '=']).display(), '7,50');
  assert.equal(run(['1', '0', '/', '4', '=']).display(), '2,50');
  assert.equal(run(['9', '9', '+', '1', '=']).display(), '100,00');
});

test('in order, no precedence of multiplication', () => {
  assert.equal(run(['1', '+', '2', '*', '3', '=']).display(), '9,00');
});

test('division by zero gives "Fehler", C clears it', () => {
  const c = run(['7', '/', '0', '=']);
  assert.equal(c.display(), 'Fehler');
  c.clear();
  assert.equal(c.display(), '0');
});

test('at most 14 digits, backspace', () => {
  assert.equal(MAX_DIGITS, 14);
  const c = run(Array(20).fill('9'));
  assert.equal(c.state.entry.length, 14);
  c.back();
  assert.equal(c.state.entry.length, 13);
});

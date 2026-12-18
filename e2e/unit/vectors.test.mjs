// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { compute, loadFixture } from './vectors.mjs';
import { isValidId } from '../../public/js/idcheck.js';

test('JS shuffle and hash match the shared fixture', async () => {
  assert.deepEqual(await compute(), loadFixture());
});

test('ID check digit', () => {
  assert.equal(isValidId('471'), true);
  assert.equal(isValidId('472'), false);
  assert.equal(isValidId('000'), false);
  assert.equal(isValidId('990'), false);
  assert.equal(isValidId('998'), true);
  assert.equal(isValidId('12'), false);
});

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Shared test vectors for shuffle, hash and hand-evaluation code (JS side).
//   node e2e/unit/vectors.mjs --write   regenerates app/tests/fixtures/vectors.json
//   node --test e2e/unit/                verifies the JS implementation against the fixture
// PHPUnit (SharedVectorsTest) verifies the PHP implementation against the same fixture.

import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';
import { webcrypto } from 'node:crypto';
import { shuffle, subSeed, fnv1a, mulberry32 } from '../../public/js/shuffle.js';
import { canonicalJson, sha256Hex } from '../../public/js/hash.js';
import { hashFields } from '../../public/js/schema.js';
import { encodeHandCode } from '../../public/js/handcode.js';

if (!globalThis.crypto) globalThis.crypto = webcrypto;

const here = dirname(fileURLToPath(import.meta.url));
export const fixturePath = join(here, '../../app/tests/fixtures/vectors.json');

export async function compute() {
  const seeds = [0, 1, 42, 123456789, 2147483647, 2147483648, 4294967295, 3735928559];
  const labels = ['P', 'F', 'P1.klasse', 'V1.auswahl', 'Ä-Ümlaut'];
  const shuffleVectors = [];
  for (const seed of seeds) {
    const next = mulberry32(seed);
    const raw = [next(), next(), next(), next(), next()];
    for (const n of [1, 2, 5, 6, 10]) {
      const list = Array.from({ length: n }, (_, i) => `x${i}`);
      shuffleVectors.push({ seed, n, raw: n === 5 ? raw : undefined, result: shuffle(list, seed) });
    }
  }
  const subSeeds = [];
  for (const seed of seeds) for (const label of labels) subSeeds.push({ seed, label, fnv: fnv1a(label), sub: subSeed(seed, label) });

  const fields = hashFields();
  const answerSets = [
    {},
    { '1-01': { klasse: 'heute', zustaendigkeit: 'sg1' }, '3-1': { auswahl: ['d', 'a', 'a'] }, '2-1': { betrag: 'b2' } },
    { '1-SNAP': { '1-02': 'diese_woche' }, '1-02': { klasse: 'heute' }, '3-1': { auswahl: [] }, '3-2': { auswahl: '' } },
    { '2-2': { nummer: '5', entscheidung: 'bewilligen', unterlage: 'anlage2' }, '3-1': { auswahl: ['ä', 'z', 'a'] } },
    { '2-2': { nummer: ['5', '4'] }, '2-3': { nummer: ['6'] } },
  ];
  const hashVectors = [];
  for (const answers of answerSets) {
    const json = canonicalJson(fields, answers);
    hashVectors.push({ answers, json, sha256: await sha256Hex(json) });
  }
  const full = {};
  for (const [item, names] of Object.entries(fields)) {
    for (const f of names) (full[item] ||= {})[f] = null;
  }
  Object.assign(full, {
    '1-01': { klasse: 'sofort', zustaendigkeit: 'sg3', schritt: 'selbst' },
    '1-06': { klasse: 'ablegen', zustaendigkeit: 'keine', schritt: 'ablegen' },
    '1-10': { klasse: 'heute', zustaendigkeit: 'sg3', schritt: 'termin_verschieben' },
    '2-1': { entscheidung: 'bewilligen', nummer: ['3'], unterlage: 'anlage1', betrag: 'b1' },
    '2-2': { entscheidung: 'nachfordern', nummer: ['1', '2', '3', '4', '5', '6'], unterlage: 'fehlt', betrag: 'b4' },
    '3-1': { auswahl: ['a', 'b', 'c', 'd'] }, '3-3': { auswahl: 'g4' }, '3-5': { auswahl: 'd' },
  });
  const codeSets = [
    { variant: 'A', code: '999', answers: {} },
    { variant: 'B', code: '471', answers: { '1-01': { klasse: 'heute', zustaendigkeit: 'sg3', schritt: 'selbst' }, '2-2': { nummer: ['4', '5'], betrag: 'b2' }, '3-1': { auswahl: ['a', 'b', 'd'] }, '3-3': { auswahl: 'g1' } } },
    { variant: 'C', code: '000', answers: full },
    { variant: 'A', code: '358', answers: { '2-3': { nummer: '6' } } },
  ];
  const handCodes = codeSets.map((c) => ({ ...c, text: encodeHandCode(c.variant, c.code, c.answers) }));
  return { shuffle: shuffleVectors.map(({ raw, ...r }) => (raw ? { ...r, raw } : r)), subSeeds, hash: hashVectors, handCodes };
}

if (process.argv.includes('--write')) {
  const v = await compute();
  writeFileSync(fixturePath, JSON.stringify(v, null, 2) + '\n');
  console.log('written', fixturePath);
}

export function loadFixture() {
  return JSON.parse(readFileSync(fixturePath, 'utf8'));
}

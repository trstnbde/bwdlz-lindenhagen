// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// The answer protocol PDF must fit on one A4 page, also in the worst case: every field answered with
// the longest option, full multiple choice, offline/audit header, hand-evaluation code. Runs in the
// browser against the in-memory API stand-in (no server needed).

import { test, expect } from '@playwright/test';
import { mkdirSync, writeFileSync } from 'node:fs';
import { installMock, mockContext } from './mock-api.mjs';

const SHOTS = 'e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });

test('answer protocol fits on one A4 page (all fields answered, longest options)', async ({ browser }) => {
  const ctx = await mockContext(browser);
  await installMock(ctx);
  const page = await ctx.newPage();
  await page.goto('/');

  const result = await page.evaluate(async () => {
    const { buildPdf } = await import('/js/pdf.js');
    const { answerFields, options, isMulti } = await import('/js/schema.js');
    const { encodeHandCode } = await import('/js/handcode.js');
    const content = await fetch('/api/content').then((r) => r.json());
    // worst case: the longest option of every field, all options for multiple choice
    const answers = {};
    for (const [item, names] of Object.entries(answerFields())) {
      for (const f of names) {
        const opts = options(content, item, f);
        const longest = [...opts].sort((a, b) => b.label.length - a.label.length)[0];
        (answers[item] ||= {})[f] = isMulti(item, f) ? opts.map((o) => o.value) : longest.value;
      }
    }
    const now = Date.now();
    const parts = {
      1: { startedAt: now - 1500000, endsAt: now - 1020000, lateAt: now - 1260000 },
      2: { startedAt: now - 960000, endsAt: now - 420000 },
      3: { startedAt: now - 360000, endsAt: now },
    };
    const session = { code: '999', variant: 'A', offline: true, untimed: true, run: { id: 'audit', date: '18.12.2026' } };
    const handCode = encodeHandCode('A', '999', answers);
    const bytes = await buildPdf({ content, session, parts, answers, hash: 'f'.repeat(64), handCode });
    const doc = await window.PDFLib.PDFDocument.load(bytes);
    // empty answers (no data at all) must also work
    const empty = await buildPdf({ content, session: { ...session, offline: false, untimed: false, run: { id: 2, date: '08.12.2026' } }, parts: {}, answers: {}, hash: '0'.repeat(64), handCode: '' });
    const emptyDoc = await window.PDFLib.PDFDocument.load(empty);
    return { pages: doc.getPageCount(), emptyPages: emptyDoc.getPageCount(), size: doc.getPage(0).getSize(), bytes: Array.from(bytes) };
  });

  expect(result.pages).toBe(1);
  expect(result.emptyPages).toBe(1);
  expect(Math.round(result.size.width)).toBe(595);
  expect(Math.round(result.size.height)).toBe(842);
  writeFileSync(`${SHOTS}/antwortprotokoll-voll.pdf`, Buffer.from(result.bytes));
  await ctx.close();
});

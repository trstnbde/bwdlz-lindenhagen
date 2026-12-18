// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Audit run of the offline mode (ID 999, run "Audit") against the in-memory API stand-in:
// no time limit, no automatic start, late message after 10 s, every part can be finished at any time.

import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { mkdirSync, readFileSync } from 'node:fs';
import { installMock, mockContext } from './mock-api.mjs';
import { decodeHandCode } from '../public/js/handcode.js';

const SHOTS = 'e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });

async function axe(page) {
  const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  return r.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`);
}

async function setupChoice(page, legend, text) {
  const group = page.locator('fieldset', { has: page.locator('legend', { hasText: legend }) }).first();
  await group.locator('label.choice', { hasText: text }).first().click();
}

async function finishPart(page, part) {
  const btn = page.getByRole('button', { name: `Teil ${part} abschließen` });
  await expect(btn).toBeEnabled();
  await btn.click();
  await page.getByRole('button', { name: `Ja, Teil ${part} abschließen` }).click();
}

test('audit run without time limit', async ({ browser }) => {
  const ctx = await mockContext(browser);
  const mock = await installMock(ctx, { offlineVariants: true });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  const downloads = [];
  page.on('download', (d) => downloads.push(d));

  // the app keeps the public content A–C on this PC
  const loaded = page.waitForResponse((r) => r.url().includes('/api/offline-content'));
  await page.goto('/');
  await loaded;
  await page.waitForTimeout(500);
  const apiBefore = mock.requests.length;

  // ID 999 -> offline setup, run "Audit": no time extension, hint instead
  await page.locator('#digit-0').click();
  await page.keyboard.type('999');
  await page.keyboard.press('Enter');
  await expect(page.locator('.offline-setup h1')).toHaveText('Notfall- und Audit-Modus');
  const ext = page.locator('.offline-setup input[type=number]');
  await expect(ext).toBeEnabled();
  await setupChoice(page, 'Lauf', 'Audit');
  await expect(ext).toBeDisabled();
  await expect(page.locator('.offline-setup__audit')).toBeVisible();
  await setupChoice(page, 'Variante', 'Variante A');
  expect(await axe(page)).toEqual([]);
  await page.screenshot({ path: `${SHOTS}/audit-setup.png` });
  await page.getByRole('button', { name: 'Offline starten' }).click();

  // explanation 1: untimed note, start only by the button
  await expect(page.locator('.brief__untimed')).toBeVisible();
  await expect(page.locator('.brief__status')).toHaveText('');
  await page.getByRole('button', { name: 'Teil 1 starten' }).click();

  // part 1: no remaining time, late message after 10 s, finishing possible with open fields
  await expect(page.locator('.pk--part')).toBeVisible();
  await expect(page.locator('#countdown')).toHaveText('ohne Zeitvorgabe');
  await expect(page.locator('#countdown-label')).toHaveText('Teil 1');
  const finish1 = page.getByRole('button', { name: 'Teil 1 abschließen' });
  await expect(finish1).toBeDisabled();
  await expect(page.locator('.pk-finish__hint')).toHaveText('Verfügbar, sobald die neue Nachricht eingegangen ist.');
  await expect(page.locator('.pk-entry', { hasText: 'Eilt: Übersicht Lehrgangsteilnahmen' })).toBeVisible({ timeout: 15000 });
  await expect(page.locator('.pk-finish__hint')).toContainText('jederzeit abschließen');
  await expect(page.locator('.pk-alert')).toBeHidden();
  expect(await axe(page)).toEqual([]);
  await page.screenshot({ path: `${SHOTS}/audit-part1.png` });
  await finishPart(page, '1');

  // explanation 2: no automatic start even after waiting
  await expect(page.getByRole('button', { name: 'Teil 2 starten' })).toBeVisible();
  await expect(page.locator('.brief__status')).toHaveText('');
  await expect(page.locator('#time-stat')).toBeHidden();
  await page.getByRole('button', { name: 'Teil 2 starten' }).click();
  await expect(page.locator('.pk--p2')).toBeVisible();
  await expect(page.locator('#countdown')).toHaveText('ohne Zeitvorgabe');
  const decide = page.locator('.pk-group', { has: page.locator('legend', { hasText: 'Entscheidung' }) }).first().getByRole('button', { name: 'Bewilligen' });
  await decide.click();
  await expect(decide).toHaveAttribute('aria-pressed', 'true');
  await finishPart(page, '2');

  // part 3 finished without any answer
  await page.getByRole('button', { name: 'Teil 3 starten' }).click();
  await expect(page.locator('.pk--p3')).toBeVisible();
  await finishPart(page, '3');

  // done: PDF saved locally, no server contact during the run
  await expect(page.locator('.done__text')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Neu starten' })).toBeVisible({ timeout: 30000 });
  expect(downloads.length).toBe(1);
  expect(downloads[0].suggestedFilename()).toMatch(/^antworten_999_\d{4}-\d{2}-\d{2}_laufaudit\.pdf$/);
  // hand-evaluation code: 6 groups of 5 unambiguous characters, decodes to ID 999, variant A
  // the answer protocol is a single A4 page
  const pdfPath = await downloads[0].path();
  const pdfBytes = readFileSync(pdfPath);
  const pdfPages = await page.evaluate(async (b64) => {
    await import('/js/pdf.js').then((m) => m.loadPdfLibs());
    const bin = Uint8Array.from(atob(b64), (c) => c.charCodeAt(0));
    return (await window.PDFLib.PDFDocument.load(bin)).getPageCount();
  }, pdfBytes.toString('base64'));
  expect(pdfPages).toBe(1);
  const handCode = (await page.locator('#hand-code').innerText()).trim();
  expect(handCode).toMatch(/^[2-9A-HJ-NP-Za-km-z]{5}(-[2-9A-HJ-NP-Za-km-z]{5}){5}$/);
  const decoded = decodeHandCode(handCode);
  expect(decoded.code).toBe('999');
  expect(decoded.variant).toBe('A');
  expect(Object.values(decoded.answers).some((f) => f.entscheidung === 'bewilligen')).toBe(true);
  const during = mock.requests.slice(apiBefore).map((r) => r.path).filter((p) => p !== '/api/offline-content' && p !== '/api/legal');
  expect(during).toEqual([]);
  expect(errors).toEqual([]);
  await ctx.close();
});

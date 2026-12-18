// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Offline emergency mode (ID 999): after the app has been opened online once, the whole
// exercise runs without any backend; the PDF is saved locally, "Neu starten" returns to login.

import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { mkdirSync } from 'node:fs';

const SHOTS = 'e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });

async function choose(page, groupLegend, optionText) {
  // parts 1–3: toggle buttons with aria-pressed
  const pk = page.locator('.pk-group', { has: page.locator('legend', { hasText: groupLegend }) }).first();
  if (await pk.count()) {
    const b = pk.getByRole('button', { name: optionText }).first();
    await b.click();
    await expect(b).toHaveAttribute('aria-pressed', 'true');
    return;
  }
  // offline setup (run, variant): radio cards
  const group = page.locator('fieldset', { has: page.locator('legend', { hasText: groupLegend }) }).first();
  await group.locator('label.choice', { hasText: optionText }).first().click();
}

test('offline emergency run with ID 999', async ({ browser }, info) => {
  const ctx = await browser.newContext({
    httpCredentials: info.project.use.httpCredentials,
    viewport: { width: 1920, height: 1080 },
    locale: 'de-DE',
    timezoneId: 'Europe/Berlin',
    acceptDownloads: true,
  });
  // test hook: 8/9/7 min -> 48/54/42 s, late message after 24 s
  await ctx.addInitScript(() => { window.__VFA_TIME_SCALE = 0.1; });
  const p = await ctx.newPage();
  const apiCalls = [];
  p.on('request', (r) => { if (r.url().includes('/api/')) apiCalls.push(r.url()); });
  const downloads = [];
  p.on('download', (d) => downloads.push(d));

  // 1. Online once: service worker installs the app shell, content A–C goes to IndexedDB
  const contentLoaded = p.waitForResponse((r) => r.url().includes('/api/offline-content') && r.status() === 200);
  await p.goto('/');
  await contentLoaded;
  await p.evaluate(() => navigator.serviceWorker.ready);
  await p.reload(); // page now controlled by the service worker
  await p.evaluate(() => navigator.serviceWorker.ready);
  await expect.poll(() => p.evaluate(() => !!navigator.serviceWorker.controller)).toBe(true);

  // 2. Network down
  await ctx.setOffline(true);
  await p.reload();
  await expect(p.locator('form.login h1')).toHaveText('Anmeldung');
  apiCalls.length = 0;

  // 3. ID 999 -> offline setup
  await p.locator('#digit-0').click();
  await p.keyboard.type('999');
  await expect(p.locator('#login-msg')).toHaveText('');
  await p.keyboard.press('Enter');
  await expect(p.locator('.offline-setup h1')).toHaveText('Notfall- und Audit-Modus');
  await p.locator('.offline-setup input[inputmode=numeric]').fill('472'); // wrong check digit
  await p.getByRole('button', { name: 'Offline starten' }).click();
  await expect(p.locator('.offline-setup .login__msg')).toContainText('Bitte prüfen Sie Ihre ID');
  await p.locator('.offline-setup input[inputmode=numeric]').fill('471');
  await p.getByRole('button', { name: 'Offline starten' }).click();
  await expect(p.locator('.offline-setup .login__msg')).toContainText('Lauf');
  await choose(p, 'Lauf', 'Lauf 2');
  await choose(p, 'Variante', 'Variante B');
  await p.screenshot({ path: `${SHOTS}/offline-setup.png` });
  const axe1 = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa']).analyze();
  expect(axe1.violations.map((v) => v.id)).toEqual([]);
  await p.getByRole('button', { name: 'Offline starten' }).click();

  // 4. Explanation 1 does not wait for a supervisor
  const start1 = p.getByRole('button', { name: 'Teil 1 starten' });
  await expect(start1).toBeEnabled();
  await expect(p.locator('#conn-status')).toHaveText('Offline-Modus');
  await expect(p.locator('#id-badge')).toHaveText('471');
  await start1.click();

  // Part 1 with variant B content and the late message
  await expect(p.locator('.pk--part')).toBeVisible();
  await p.locator('.pk-entry', { hasText: 'Übersicht Lehrgangsteilnahmen' }).click();
  await choose(p, 'Klasse', 'Diese Woche');
  await choose(p, 'Zuständigkeit', 'Sg 3 Personal');
  await expect(p.locator('.pk-save')).toContainText('Lokal gespeichert');
  await p.reload(); // offline reload keeps the session
  await expect(p.locator('.pk--part')).toBeVisible();
  await expect(p.locator('.pk-entry', { hasText: 'Übersicht Lehrgangsteilnahmen' }).first().getByRole('img', { name: /teilweise eingeordnet/ })).toBeVisible();
  const late = p.locator('.pk-entry', { hasText: 'Eilt: Übersicht Lehrgangsteilnahmen' });
  await expect(late).toBeVisible({ timeout: 60000 });

  // Parts 2 and 3
  const start2 = p.getByRole('button', { name: 'Teil 2 starten' });
  await expect(start2).toBeVisible({ timeout: 90000 });
  await start2.click();
  await expect(p.locator('.pk--p2')).toBeVisible();
  await p.locator('.pk-entry', { hasText: 'Fall 1' }).click();
  await p.getByRole('tab', { name: 'Anlage 1' }).click();
  await expect(p.locator('.pk-mail')).toContainText('132,40'); // variant B numbers
  await choose(p, 'Entscheidung', 'Bewilligen');
  const start3 = p.getByRole('button', { name: 'Teil 3 starten' });
  await expect(start3).toBeVisible({ timeout: 90000 });
  await start3.click();
  await expect(p.locator('.pk--p3')).toBeVisible();
  await choose(p, 'Lieferzeit', 'Angebot A');

  // Done: PDF saved locally, no server contact at all
  await expect(p.locator('.done__text')).toBeVisible({ timeout: 90000 });
  await expect(p.locator('.done')).toContainText('Offline-Modus');
  const restart = p.getByRole('button', { name: 'Neu starten' });
  await expect(restart).toBeVisible({ timeout: 30000 });
  await p.screenshot({ path: `${SHOTS}/offline-done.png` });
  expect(downloads.length).toBe(1);
  expect(downloads[0].suggestedFilename()).toMatch(/^antworten_471_\d{4}-\d{2}-\d{2}_lauf2\.pdf$/);
  await downloads[0].saveAs(`${SHOTS}/${downloads[0].suggestedFilename()}`);
  expect(apiCalls.filter((u) => !u.includes('/api/offline-content') && !u.includes('/api/legal'))).toEqual([]);

  // Neu starten -> login for the next candidate
  await restart.click();
  await expect(p.locator('form.login h1')).toHaveText('Anmeldung');
  await ctx.setOffline(false);
});

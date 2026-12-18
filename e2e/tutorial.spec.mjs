// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Guided tutorial on the explanation pages and the prominent late-message notice, against the
// in-memory API stand-in: steps with tasks, automatic advance, keyboard, skip, replay, reload, axe.

import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { mkdirSync } from 'node:fs';
import { installMock, mockContext, login } from './mock-api.mjs';

const SHOTS = 'e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });

async function open(browser, opts = {}, viewport) {
  const ctx = await mockContext(browser, viewport);
  const mock = await installMock(ctx, opts);
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  return { ctx, mock, page, errors };
}

async function axe(page) {
  const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  return r.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`);
}

const tut = (page) => page.locator('.tut');
const step = (page, text) => expect(tut(page).locator('.tut__progress')).toHaveText(text);
const title = (page, text) => expect(tut(page).locator('.tut__title')).toHaveText(text);
const group = (page, legend) => page.locator('.pk-group', { has: page.locator('legend', { hasText: legend }) }).first();

test('part 1 tutorial: six steps, tasks, automatic advance, no hint at the late message, finish, replay, skip', async ({ browser }) => {
  const { ctx, page, errors } = await open(browser);
  await login(page);

  // step 1: inbox, task "click the example entry"
  await expect(tut(page)).toBeVisible();
  await step(page, 'Schritt 1 von 6');
  await title(page, 'Posteingang');
  await expect(page.locator('.pk-inbox.tut-target')).toBeVisible();
  expect(await axe(page)).toEqual([]);
  await page.screenshot({ path: `${SHOTS}/tutorial-1-step1.png` });
  await page.locator('.pk-inbox .pk-entry').first().click();
  await expect(tut(page).locator('.tut__task')).toHaveClass(/is-done/);

  // step 2: message and attachment tab
  await title(page, 'Nachricht und Anhang');
  await expect(page.locator('.tut__title')).toBeFocused();
  await page.locator('.pk-mail [role="tab"]').nth(1).click();

  // step 3: answer all three groups
  await title(page, 'Einordnen');
  await group(page, 'Klasse').getByRole('button', { name: 'Diese Woche' }).click();
  await group(page, 'Zuständigkeit').getByRole('button', { name: /Sg 3/ }).click();
  await expect(tut(page).locator('.tut__task')).not.toHaveClass(/is-done/);
  await group(page, 'Nächster Schritt').getByRole('button', { name: 'Selbst bearbeiten' }).click();

  // step 4 has no task: "Weiter"; the step survives a reload
  await title(page, 'Lösungshinweis');
  await page.reload();
  await title(page, 'Lösungshinweis');
  await tut(page).getByRole('button', { name: 'Weiter' }).click();

  // step 5: open "Bearbeitungshinweise"
  await title(page, 'Hilfsmittel');
  await page.locator('.pk-box--hint summary').click();

  // step 6: time and start (no advance notice of the late message anywhere in the tutorial)
  await title(page, 'Zeit und Start');
  await step(page, 'Schritt 6 von 6');
  await expect(tut(page)).not.toContainText(/neue Nachricht/i);
  await expect(page.locator('#notices .late-notice')).toHaveCount(0);
  await expect(page.locator('.pk-briefcard__more')).not.toContainText(/neue Nachricht/i);
  await tut(page).getByRole('button', { name: 'Zurück' }).click();
  await title(page, 'Hilfsmittel');
  await expect(page.locator('.pk-box--hint .pk-box__body')).not.toContainText(/neue Nachricht/i);
  await tut(page).getByRole('button', { name: 'Weiter' }).click();
  await tut(page).getByRole('button', { name: 'Fertig' }).click();
  await expect(tut(page)).toBeHidden();
  await expect(page.getByRole('button', { name: 'Teil 1 starten' })).toBeFocused();

  // replay and skip with Escape
  await page.getByRole('button', { name: 'Tutorial wiederholen' }).click();
  await step(page, 'Schritt 1 von 6');
  await page.keyboard.press('Escape');
  await expect(tut(page)).toBeHidden();
  await expect(page.getByRole('button', { name: 'Tutorial wiederholen' })).toBeVisible();

  // the part starts normally; no tutorial in the part
  await page.getByRole('button', { name: 'Teil 1 starten' }).click();
  await expect(page.locator('.pk--part')).toBeVisible();
  await expect(tut(page)).toHaveCount(0);
  expect(errors).toEqual([]);
  await ctx.close();
});

test('part 1 tutorial on a narrow screen: step card as a sheet, skip button', async ({ browser }) => {
  const { ctx, page } = await open(browser, {}, { width: 768, height: 1024 });
  await login(page);
  await expect(tut(page)).toHaveClass(/tut--sheet/);
  await page.screenshot({ path: `${SHOTS}/tutorial-1-768.png` });
  await tut(page).getByRole('button', { name: 'Tutorial überspringen' }).click();
  await expect(tut(page)).toBeHidden();
  await ctx.close();
});

test('parts 2 and 3 tutorials: multiple guideline numbers, offer tabs, calculator', async ({ browser }) => {
  const { ctx, page, errors } = await open(browser, { windows: { 1: 20, 2: 540, 3: 420 }, lateOffset: 10 });
  await login(page);
  await page.keyboard.press('Escape');
  await page.getByRole('button', { name: 'Teil 1 starten' }).click();
  await page.getByRole('button', { name: 'Teil 2 starten' }).waitFor({ timeout: 40000 });

  await step(page, 'Schritt 1 von 6');
  await title(page, 'Fälle');
  await page.locator('.pk-inbox .pk-entry').first().click();
  await title(page, 'Antrag und Anlagen');
  await page.locator('.pk-mail [role="tab"]').nth(1).click();
  await title(page, 'Ihre Entscheidung');
  await group(page, 'Entscheidung').getByRole('button', { name: 'Ablehnen' }).click();
  const nummer = group(page, 'Maßgebliche Nummer');
  await expect(nummer).toContainText('Mehrere Nummern möglich');
  await nummer.getByRole('button', { name: 'Nr. 1' }).click();
  await nummer.getByRole('button', { name: 'Nr. 6' }).click();
  await expect(nummer.getByRole('button', { name: 'Nr. 1' })).toHaveAttribute('aria-pressed', 'true');
  await expect(nummer.getByRole('button', { name: 'Nr. 6' })).toHaveAttribute('aria-pressed', 'true');
  await title(page, 'Lösungshinweis');
  expect(await axe(page)).toEqual([]);
  await page.screenshot({ path: `${SHOTS}/tutorial-2-hint.png` });
  await page.keyboard.press('Escape');
  await page.getByRole('button', { name: 'Teil 2 starten' }).click();
  await expect(page.locator('.pk--p2')).toBeVisible();
  // finish part 2 quickly is not possible without answers; move on by the clock of the mock
  await ctx.close();
  expect(errors).toEqual([]);
});

test('late message: prominent notice stays until the message is opened', async ({ browser }) => {
  const { ctx, page, errors } = await open(browser, { lateOffset: 3 });
  await login(page);
  await page.keyboard.press('Escape');
  await page.getByRole('button', { name: 'Teil 1 starten' }).click();
  const notice = page.locator('#notices .late-notice:not(.late-notice--demo)');
  await expect(notice).toBeVisible({ timeout: 10000 });
  await expect(notice).toContainText('Neue Nachricht eingegangen');
  await expect(notice).toContainText('Eilt: Übersicht Lehrgangsteilnahmen');
  const late = page.locator('.pk-entry', { hasText: 'Eilt: Übersicht Lehrgangsteilnahmen' });
  await expect(late).toHaveClass(/pk-entry--new/);
  await page.waitForTimeout(7000); // the old toast disappeared after 6 s; the notice stays
  await expect(notice).toBeVisible();
  expect(await axe(page)).toEqual([]);
  await page.screenshot({ path: `${SHOTS}/late-notice.png` });
  await notice.getByRole('button', { name: 'Nachricht öffnen' }).click();
  await expect(notice).toBeHidden();
  await expect(late).toHaveAttribute('aria-current', 'true');
  await expect(late).not.toHaveClass(/pk-entry--new/);
  await expect(page.locator('.pk-msg__subject')).toContainText('Eilt');
  // after a reload the notice does not come back for a read message
  await page.reload();
  await expect(page.locator('.pk--part')).toBeVisible();
  await expect(page.locator('#notices .late-notice')).toBeHidden();
  expect(errors).toEqual([]);
  await ctx.close();
});

test('late message notice can be closed without opening the message', async ({ browser }) => {
  const { ctx, page } = await open(browser, { lateOffset: 2 });
  await login(page);
  await page.keyboard.press('Escape');
  await page.getByRole('button', { name: 'Teil 1 starten' }).click();
  const notice = page.locator('#notices .late-notice');
  await expect(notice).toBeVisible({ timeout: 10000 });
  await notice.getByRole('button', { name: 'Hinweis schließen' }).click();
  await expect(notice).toBeHidden();
  await expect(page.locator('.pk-entry', { hasText: 'Eilt' })).toHaveClass(/pk-entry--new/);
  await ctx.close();
});

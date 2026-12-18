// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Parts 2 and 3 in the layout "Arbeitsplatz" against the in-memory API stand-in (no server):
// list, document tabs, toggle buttons (single and multiple choice), boxes, warning field,
// finishing early, keyboard order, axe and screenshots.

import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { mkdirSync } from 'node:fs';
import { installMock, mockContext, login } from './mock-api.mjs';

const SHOTS = 'e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });
const SIZES = [[1920, 1080], [1440, 900], [390, 844]];

async function open(browser, windows = { 1: 3, 2: 540, 3: 420 }, extra = {}) {
  const ctx = await mockContext(browser);
  const mock = await installMock(ctx, { windows, lateOffset: 1, ...extra });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  return { ctx, mock, page, errors };
}

/** Part 1 lasts 3 s here; then the explanation of part 2 follows. */
async function toBrief2(page) {
  await login(page);
  await page.getByRole('button', { name: 'Teil 1 starten' }).click();
  await expect(page.getByRole('button', { name: 'Teil 2 starten' })).toBeVisible({ timeout: 15000 });
}

const group = (page, legend) => page.locator('.pk-group', { has: page.locator('legend', { hasText: legend }) });
const option = (page, legend, name) => group(page, legend).getByRole('button', { name, exact: true });
const entry = (page, text) => page.locator('.pk-entry', { hasText: text });

async function axe(page) {
  const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  return r.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`);
}

async function shots(page, name) {
  await page.waitForTimeout(250); // let 120–150 ms transitions finish
  for (const [w, h] of SIZES) {
    await page.setViewportSize({ width: w, height: h });
    await page.screenshot({ path: `${SHOTS}/${name}-${w}x${h}.png`, fullPage: w < 1000 });
  }
  await page.setViewportSize({ width: 1920, height: 1080 });
}

/** Press the first option of every group of the selected item. */
async function answerAll(page) {
  const groups = page.locator('.pk-answers .pk-group');
  const n = await groups.count();
  for (let i = 0; i < n; i++) await groups.nth(i).locator('.pk-option').first().click();
}

test('part 2: cases, document tabs, decision groups, amount only for cases 1 and 2, finish early', async ({ browser }) => {
  const { ctx, mock, page, errors } = await open(browser);
  await toBrief2(page);
  // explanation page in the same layout, example answers stay local
  await expect(page.locator('.pk--brief-2 .pk-mail')).toContainText('Beispiel – wird nicht bewertet');
  await option(page, 'Entscheidung', 'Bewilligen').click();
  await expect(option(page, 'Entscheidung', 'Bewilligen')).toHaveAttribute('aria-pressed', 'true');
  expect(await axe(page)).toEqual([]);
  await shots(page, 'teil2-beispiel');
  const before = mock.answers.length;
  await page.getByRole('button', { name: 'Teil 2 starten' }).click();
  await expect(page.locator('.pk--p2')).toBeVisible();
  expect(mock.answers.length).toBe(before); // the example was not transmitted

  await expect(page.locator('#progress [aria-current="step"]')).toContainText('Antragsbearbeitung');
  await expect(page.locator('#countdown')).toHaveAttribute('aria-label', 'Restzeit Teil 2');
  await expect(page.locator('.pk-entry')).toHaveCount(5);
  await expect(page.locator('.pk-inbox__count')).toHaveText('0 von 5 entschieden');
  const boxes = page.locator('.pk-aids > details');
  await expect(boxes).toHaveCount(3);
  for (let i = 0; i < 3; i++) await expect(boxes.nth(i)).not.toHaveAttribute('open', '');
  await expect(page.locator('.infobox, .split, .workspace')).toHaveCount(0);
  expect(await page.evaluate(() => document.scrollingElement.scrollHeight <= window.innerHeight + 1)).toBe(true);

  // the application is an e-mail: sender and time in the list, enclosures as attachment tabs
  await expect(entry(page, 'Personalrecht')).toContainText('Beschäftigte, Sg 3');
  await expect(entry(page, 'Personalrecht')).toContainText('07:12');
  await expect(entry(page, 'Personalrecht').getByRole('img', { name: 'mit Anhang' })).toBeVisible();
  await entry(page, 'Personalrecht').click();
  const tabs = page.locator('.pk-mail [role="tab"]');
  await expect(tabs).toHaveText(['Antrag', 'Anlage 1', 'Anlage 2']);
  await expect(page.locator('.pk-msg__from')).toHaveText('Beschäftigte, Sg 3');
  await expect(page.locator('.pk-msg__body')).toContainText('Antrag auf Erstattung von Fahrkosten');
  await page.getByRole('button', { name: /Anlage 1\.pdf/ }).click();
  await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
  await expect(page.locator('.pk-mail [role="tabpanel"]')).toContainText('297,00 €');
  await page.keyboard.press('ArrowRight');
  await expect(tabs.nth(2)).toHaveAttribute('aria-selected', 'true');
  await expect(page.locator('.pk-mail__pos')).toContainText(/Fall \d von 5/);
  await page.locator('.pk-answers').getByRole('button', { name: 'Nächster Fall' }).click();
  await expect(page.locator('.pk-mail [role="tab"]').first()).toHaveAttribute('aria-selected', 'true');

  // groups: amount only for cases 1 and 2
  await entry(page, 'Personalrecht').click();
  await expect(group(page, 'Erstattungsbetrag')).toHaveCount(1);
  await expect(page.locator('.pk-answers__status')).toHaveText('4 von 4 Angaben offen');
  await entry(page, 'Englisch im Beruf').click();
  await expect(group(page, 'Erstattungsbetrag')).toHaveCount(0);
  await expect(group(page, 'Maßgebliche Nummer').locator('.pk-option')).toHaveCount(6);
  // every group in a grid of four columns with icons, like part 1
  const colCounts = await page.locator('.pk-answers .pk-options').evaluateAll((els) => els.map((e) => getComputedStyle(e).gridTemplateColumns.split(' ').length));
  expect(colCounts).toEqual(colCounts.map(() => 4));
  expect(await page.locator('.pk-answers .pk-option:not(:has(svg.pk-option__icon))').count()).toBe(0);
  await option(page, 'Entscheidung', 'Ablehnen').click();
  await option(page, 'Entscheidung', 'Bewilligen').click();
  await expect(group(page, 'Entscheidung').locator('[aria-pressed="true"]')).toHaveCount(1);
  // "Maßgebliche Nummer der Richtlinie": multiple choice with a hint, sent as a list
  await expect(group(page, 'Maßgebliche Nummer')).toContainText('Mehrere Nummern möglich');
  await option(page, 'Maßgebliche Nummer', 'Nr. 4').click();
  await option(page, 'Maßgebliche Nummer', 'Nr. 6').click();
  await expect(group(page, 'Maßgebliche Nummer').locator('[aria-pressed="true"]')).toHaveCount(2);
  await option(page, 'Maßgebliche Nummer', 'Nr. 6').click();
  await expect(group(page, 'Maßgebliche Nummer').locator('[aria-pressed="true"]')).toHaveCount(1);
  await expect.poll(() => mock.answers.filter((a) => a.item === '2-3' && a.field === 'entscheidung').map((a) => a.value).pop()).toBe('bewilligen');
  await expect.poll(() => JSON.stringify(mock.answers.filter((a) => a.item === '2-3' && a.field === 'nummer').map((a) => a.value).pop())).toBe('["4"]');
  await expect(page.locator('.pk-save')).toHaveText(/Gespeichert \d\d:\d\d:\d\d/);
  await expect(entry(page, 'Englisch im Beruf').getByRole('img', { name: /teilweise entschieden, 2 von 3/ })).toBeVisible();

  // instructions contain the guideline
  await boxes.nth(0).locator('summary').click();
  await expect(boxes.nth(0)).toContainText('Richtlinie zur Erstattung von Fahrkosten');
  await expect(boxes.nth(0).locator('h3').first()).toHaveText('Aufgabe');
  await expect(boxes.nth(0)).toContainText('als E-Mail eingegangen');
  await expect(boxes.nth(0)).not.toContainText('gelben Kasten über');
  await expect(boxes.nth(0)).not.toContainText('in Teil 3 zur Verfügung');
  await expect(boxes.nth(0)).toContainText('Nr. 6');
  await boxes.nth(1).locator('summary').click();
  await expect(boxes.nth(1).getByRole('button', { name: 'Prozent' })).toHaveCount(0);
  expect(await axe(page)).toEqual([]);
  await boxes.nth(0).locator('summary').click();
  await boxes.nth(1).locator('summary').click();
  await entry(page, 'Personalrecht').click();
  await shots(page, 'teil2-normal');

  // finish early once all cases are decided
  const finish = page.getByRole('button', { name: 'Teil 2 abschließen' });
  await expect(finish).toBeDisabled();
  for (let i = 0; i < 5; i++) {
    await page.locator('.pk-entry').nth(i).click();
    await answerAll(page);
  }
  await expect(page.locator('.pk-inbox__count')).toHaveText('5 von 5 entschieden');
  await expect(finish).toBeEnabled();
  await finish.click();
  await page.getByRole('button', { name: 'Ja, Teil 2 abschließen' }).click();
  await expect(page.getByRole('button', { name: 'Teil 3 starten' })).toBeVisible();
  await expect.poll(() => mock.requests.some((r) => r.path === '/api/part/2/finish')).toBe(true);
  expect(errors).toEqual([]);
  await ctx.close();
});

test('part 3: offers, multiple choice in question 1, % key, finish early leads to the end', async ({ browser }) => {
  const { ctx, mock, page, errors } = await open(browser, { 1: 3, 2: 2, 3: 420 });
  await toBrief2(page);
  await page.getByRole('button', { name: 'Teil 2 starten' }).click(); // part 2 lasts 2 s here
  await expect(page.getByRole('button', { name: 'Teil 3 starten' })).toBeVisible({ timeout: 15000 });
  await expect(page.locator('.pk--brief-3 .pk-mail')).toContainText('Beispiel – wird nicht bewertet');
  await expect(page.locator('.pk--brief-3 .pk-mail [role="tab"]')).toHaveCount(4);
  expect(await axe(page)).toEqual([]);
  await shots(page, 'teil3-beispiel');
  await page.getByRole('button', { name: 'Teil 3 starten' }).click();
  await expect(page.locator('.pk--p3')).toBeVisible();
  await expect(page.locator('.pk-entry')).toHaveCount(5);
  await expect(page.locator('.pk-inbox__count')).toHaveText('0 von 5 beantwortet');
  // one tab per offer instead of a table
  const offerTabs = page.locator('.pk-mail [role="tab"]');
  await expect(offerTabs).toHaveText(['Angebot A', 'Angebot B', 'Angebot C', 'Angebot D']);
  await expect(page.locator('.pk-mail table')).toHaveCount(0);
  await expect(page.locator('.pk-mail [role="tabpanel"]')).toContainText('39,90 €');
  await offerTabs.nth(1).click();
  await expect(page.locator('.pk-mail [role="tabpanel"]')).toContainText('42,50 €');
  await expect(page.locator('.pk-mail [role="tabpanel"]')).toContainText('Lieferzeit');
  await page.keyboard.press('End');
  await expect(offerTabs.nth(3)).toHaveAttribute('aria-selected', 'true');
  await expect(page.locator('.pk-mail [role="tabpanel"]')).toContainText('nach Fristende');

  // question 1: multiple choice, the value is a list; options in a fixed order
  await entry(page, 'Frage 1').click();
  const q1 = page.locator('.pk-answers .pk-group');
  await expect(q1.locator('.pk-option__label')).toHaveText(['Angebot A', 'Angebot B', 'Angebot C', 'Angebot D']);
  await expect(q1).toContainText('Mehrere Antworten möglich');
  await q1.getByRole('button', { name: 'Angebot A', exact: true }).click();
  await q1.getByRole('button', { name: 'Angebot B', exact: true }).click();
  await expect(q1.locator('[aria-pressed="true"]')).toHaveCount(2);
  await expect.poll(() => JSON.stringify([...(mock.answers.filter((a) => a.item === '3-1').pop()?.value || [])].sort())).toBe('["a","b"]');
  await q1.getByRole('button', { name: 'Angebot A', exact: true }).click();
  await expect(q1.locator('[aria-pressed="true"]')).toHaveCount(1);
  await expect.poll(() => JSON.stringify(mock.answers.filter((a) => a.item === '3-1').pop()?.value)).toBe('["b"]');
  await expect(page.locator('.pk-answers__status')).toHaveText('Vollständig');

  // amounts ascending (question 3)
  await entry(page, 'Frage 3').click();
  const amounts = await page.locator('.pk-answers .pk-option__label').allInnerTexts();
  const num = (x) => Number(x.replace(/[^\d,]/g, '').replace(',', '.'));
  expect(amounts.map(num)).toEqual([...amounts.map(num)].sort((a, b) => a - b));
  await entry(page, 'Frage 1').click();

  // single choice
  await page.locator('.pk-answers').getByRole('button', { name: 'Nächste Frage' }).click();
  await expect(page.locator('.pk-mail__pos')).toContainText('Frage 2 von 5');
  await expect(page.locator('.pk-answers__status')).toHaveText('Antwort offen');
  await page.locator('.pk-answers .pk-option').nth(0).click();
  await page.locator('.pk-answers .pk-option').nth(1).click();
  await expect(page.locator('.pk-answers [aria-pressed="true"]')).toHaveCount(1);

  // instructions with the procurement guideline, calculator with % key
  const boxes = page.locator('.pk-aids > details');
  for (let i = 0; i < 3; i++) await expect(boxes.nth(i)).not.toHaveAttribute('open', '');
  await boxes.nth(0).locator('summary').click();
  await expect(boxes.nth(0)).toContainText('Beschaffungsrichtlinie');
  await expect(boxes.nth(0)).toContainText('Reiter „Angebot A“ bis „Angebot D“');
  await expect(boxes.nth(0)).not.toContainText('Unter den Fragen steht');
  await boxes.nth(1).locator('summary').click();
  const calc = boxes.nth(1).locator('.calc');
  await expect(calc.getByRole('button', { name: 'Prozent' })).toHaveCount(1);
  await calc.click();
  await page.keyboard.type('12*42,5=');
  await expect(calc.locator('output')).toHaveText('510,00');
  expect(await axe(page)).toEqual([]);
  await boxes.nth(0).locator('summary').click();
  await boxes.nth(1).locator('summary').click();
  await shots(page, 'teil3-normal');

  // finish early: the exercise ends
  for (let i = 0; i < 5; i++) {
    await page.locator('.pk-entry').nth(i).click();
    if (!(await page.locator('.pk-answers [aria-pressed="true"]').count())) await page.locator('.pk-answers .pk-option').first().click();
  }
  await expect(page.locator('.pk-inbox__count')).toHaveText('5 von 5 beantwortet');
  await page.getByRole('button', { name: 'Teil 3 abschließen' }).click();
  await expect(page.getByText('Die Übung ist dann beendet.')).toBeVisible();
  await page.getByRole('button', { name: 'Ja, Teil 3 abschließen' }).click();
  await expect(page.locator('.done')).toContainText('Übung abgeschlossen', { timeout: 15000 });
  await expect.poll(() => mock.requests.some((r) => r.path === '/api/part/3/finish')).toBe(true);
  await expect.poll(() => mock.requests.some((r) => r.path === '/api/submit')).toBe(true);
  expect(errors).toEqual([]);
  await ctx.close();
});

test('warning field in parts 2 and 3, keyboard order 1 → 2 → 3', async ({ browser }) => {
  const { ctx, page } = await open(browser, { 1: 3, 2: 124, 3: 124 }, { warnAt: 120 });
  await toBrief2(page);
  await page.getByRole('button', { name: 'Teil 2 starten' }).click();
  await expect(page.locator('.pk--p2')).toBeVisible();
  await expect(page.locator('.pk-alert')).toBeHidden();
  await expect(page.locator('.pk-alert')).toBeVisible({ timeout: 10000 });
  await expect(page.locator('.pk-alert')).toContainText('5 von 5 Fällen sind noch nicht vollständig entschieden');
  await expect(page.locator('.banner--time')).toHaveCount(0);
  expect(await axe(page)).toEqual([]);
  await shots(page, 'teil2-hinweis');

  // keyboard: columns are reached in order
  await page.locator('#main').focus();
  const cols = [];
  for (let i = 0; i < 80; i++) {
    await page.keyboard.press('Tab');
    const c = await page.evaluate(() => {
      const el = document.activeElement;
      const col = el?.closest('.pk__col');
      if (!col) return el?.closest('footer') ? 9 : 0;
      return col.classList.contains('pk__col--inbox') ? 1 : col.classList.contains('pk__col--main') ? 2 : 3;
    });
    if (c === 9) break;
    if (c) cols.push(c);
  }
  expect([...cols].sort()).toEqual(cols);
  expect(new Set(cols)).toEqual(new Set([1, 2, 3]));
  // keyboard choice
  const btn = option(page, 'Entscheidung', 'Ablehnen');
  await btn.focus();
  await page.keyboard.press('Space');
  await expect(btn).toHaveAttribute('aria-pressed', 'true');

  // part 3 shows its own text (after part 2 ends)
  await expect(page.getByRole('button', { name: 'Teil 3 starten' })).toBeVisible({ timeout: 140000 });
  await page.getByRole('button', { name: 'Teil 3 starten' }).click();
  await expect(page.locator('.pk-alert')).toBeVisible({ timeout: 10000 });
  await expect(page.locator('.pk-alert')).toContainText('5 von 5 Fragen sind noch nicht beantwortet');
  expect(await axe(page)).toEqual([]);
  await shots(page, 'teil3-hinweis');
  await ctx.close();
});

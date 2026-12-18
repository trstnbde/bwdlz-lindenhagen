// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Part 1 "Postkorb" (layout "Arbeitsplatz") against the in-memory API stand-in, no server needed:
// tabs, single choice with aria-pressed and autosave, warning field at the threshold, calculator,
// collapsed boxes, finishing a part early, a keyboard-only run, axe and screenshots.

import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { mkdirSync } from 'node:fs';
import { installMock, mockContext, login } from './mock-api.mjs';

const SHOTS = 'e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });
const SIZES = [[1920, 1080], [1440, 900], [390, 844]];

/** Test-only attachment on message 1-01 (the sample content itself has none). */
const withAttachment = (c) => {
  c.teil1.messages[0].attachments = [{
    name: 'Rechnung_Testanhang.pdf',
    pages: 1,
    fields: [{ label: 'Rechnungsnummer', value: 'TEST-0001' }, { label: 'Betrag', value: '1,00 €' }, { label: 'Hinweis', value: 'Nur Testdaten' }],
  }];
  return c;
};

async function open(browser, opts = {}, viewport) {
  const ctx = await mockContext(browser, viewport);
  const mock = await installMock(ctx, opts);
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  return { ctx, mock, page, errors };
}

async function startPart1(page) {
  await login(page);
  await page.getByRole('button', { name: 'Teil 1 starten' }).click();
  await expect(page.locator('.pk--part')).toBeVisible();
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
    await page.screenshot({ path: `${SHOTS}/postkorb-${name}-${w}x${h}.png`, fullPage: w < 1000 });
  }
  await page.setViewportSize({ width: 1920, height: 1080 });
}

test('layout, collapsed boxes, no page scroll, axe and screenshots', async ({ browser }) => {
  const { ctx, page, errors } = await open(browser);
  await login(page);
  // example page uses the same layout
  await expect(page.locator('.pk--brief .pk-mail')).toContainText('Beispiel – wird nicht bewertet');
  await option(page, 'Klasse', 'Diese Woche').click();
  await expect(option(page, 'Klasse', 'Diese Woche')).toHaveAttribute('aria-pressed', 'true');
  expect(await axe(page)).toEqual([]);
  await shots(page, 'beispiel');

  await page.getByRole('button', { name: 'Teil 1 starten' }).click();
  await expect(page.locator('.pk--part')).toBeVisible();
  // header: active step, time and ID
  await expect(page.locator('#progress [aria-current="step"]')).toContainText('Postkorb');
  await expect(page.locator('#countdown')).toHaveAttribute('role', 'timer');
  await expect(page.locator('#countdown')).toHaveAttribute('aria-label', 'Restzeit Teil 1');
  await expect(page.locator('#id-badge')).toHaveText('471');
  // removed: rail, command bar, waffle
  await expect(page.locator('#rail, .commandbar, .waffle')).toHaveCount(0);

  // the three boxes are collapsed on load
  const boxes = page.locator('.pk-aids > details');
  await expect(boxes).toHaveCount(3);
  for (let i = 0; i < 3; i++) await expect(boxes.nth(i)).not.toHaveAttribute('open', '');
  await expect(page.locator('.pk-entry')).toHaveCount(10);
  await expect(page.locator('.pk-inbox__count')).toHaveText('0 von 10 eingeordnet');
  expect(await page.evaluate(() => document.scrollingElement.scrollHeight <= window.innerHeight + 1)).toBe(true);
  expect(await axe(page)).toEqual([]);
  await shots(page, 'normal');

  // boxes open on click; the instructions contain the task and the plan of responsibilities
  await boxes.nth(0).locator('summary').click();
  await expect(boxes.nth(0)).toHaveAttribute('open', '');
  await expect(boxes.nth(0)).toContainText('Geschäftsverteilungsplan');
  await expect(boxes.nth(0)).toContainText('frei erfunden');
  await expect(boxes.nth(0).locator('h3').first()).toHaveText('Aufgabe');
  // inside the box the task does not point to the box itself
  await expect(boxes.nth(0)).toContainText('Maßgeblich ist der Geschäftsverteilungsplan.');
  await expect(boxes.nth(0)).not.toContainText('rechts im gelben Kasten');
  await expect(boxes.nth(0)).not.toContainText('über der Nachricht');
  await expect(boxes.nth(0)).not.toContainText('Teil 1: Postkorb (8 Minuten)'); // headline only on the explanation page
  await boxes.nth(1).locator('summary').click();
  await boxes.nth(2).locator('summary').click();
  // notepad: kept on this PC across a reload (never transmitted)
  const notes = page.getByLabel('Notizen (werden nicht gespeichert und nicht bewertet)');
  await expect(notes).toBeVisible();
  await notes.fill('Notiz: 1-02 prüfen');
  await page.waitForTimeout(600);
  await page.reload();
  await expect(page.locator('.pk--part')).toBeVisible();
  await page.locator('.pk-aids > details').nth(2).locator('summary').click();
  await expect(page.getByLabel('Notizen (werden nicht gespeichert und nicht bewertet)')).toHaveValue('Notiz: 1-02 prüfen');
  for (const i of [0, 1]) await page.locator('.pk-aids > details').nth(i).locator('summary').click();
  expect(await axe(page)).toEqual([]);
  await page.screenshot({ path: `${SHOTS}/postkorb-kaesten-1920x1080.png` });
  expect(errors).toEqual([]);
  await ctx.close();
});

test('tabs: attachment tab, arrow keys and reset to "Nachricht" on a new entry', async ({ browser }) => {
  const { ctx, page, errors } = await open(browser, { content: withAttachment });
  await startPart1(page);
  // attachments of the content itself: train tickets of 1-03, weekday with the time
  await entry(page, 'Antrag auf Fahrkostenerstattung').click();
  await expect(page.locator('.pk-mail [role="tab"]')).toHaveText(['Nachricht', 'Bahnfahrkarten.pdf']);
  await expect(page.locator('.pk-msg__when')).toHaveText('Mo 07:31');
  await page.getByRole('button', { name: /Bahnfahrkarten\.pdf/ }).click();
  await expect(page.locator('.pk-mail [role="tabpanel"]')).toContainText('nicht beigefügt');
  // without attachment: "Keine Anhänge"
  await entry(page, 'Speiseplan').click();
  await expect(page.locator('.pk-mail [role="tab"]')).toHaveCount(1);
  await expect(page.locator('.pk-mail__none')).toHaveText('Keine Anhänge');

  await entry(page, 'Rechnung Nr. 2026-1184').click();
  const tabs = page.locator('.pk-mail [role="tab"]');
  await expect(tabs).toHaveCount(2);
  await expect(page.locator('.pk-mail__none')).toHaveCount(0);
  await expect(entry(page, 'Rechnung Nr. 2026-1184').getByRole('img', { name: 'mit Anhang' })).toBeVisible();
  await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'true');
  const panel = page.locator('.pk-mail [role="tabpanel"]');
  await expect(tabs.nth(0)).toHaveAttribute('aria-controls', await panel.getAttribute('id'));
  // file tile opens the attachment tab
  await page.getByRole('button', { name: /Rechnung_Testanhang\.pdf/ }).click();
  await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
  await expect(panel).toContainText('TEST-0001');
  expect(await axe(page)).toEqual([]);
  await shots(page, 'anhang');
  // arrow keys switch tabs
  await tabs.nth(1).focus();
  await page.keyboard.press('ArrowLeft');
  await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'true');
  await expect(tabs.nth(0)).toBeFocused();
  await page.keyboard.press('ArrowRight');
  await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
  // next entry: back on "Nachricht"
  const pos = await page.locator('.pk-mail__pos').innerText();
  await page.getByRole('button', { name: 'Nächster Eingang' }).first().click();
  await expect(page.locator('.pk-mail__pos')).not.toHaveText(pos);
  await expect(page.locator('.pk-mail [role="tab"]').first()).toHaveAttribute('aria-selected', 'true');
  await expect(page.locator('.pk-mail [role="tab"]').first()).toContainText('Nachricht');
  // first entry: "previous" is disabled
  await page.locator('.pk-entry').first().click();
  await expect(page.getByRole('button', { name: 'Vorheriger Eingang' })).toBeDisabled();
  expect(errors).toEqual([]);
  await ctx.close();
});

test('single choice per group with aria-pressed, autosave and save line', async ({ browser }) => {
  const { ctx, mock, page, errors } = await open(browser);
  await startPart1(page);
  await entry(page, 'Speiseplan').click();
  await option(page, 'Klasse', 'Heute').click();
  await option(page, 'Klasse', 'Sofort').click();
  await expect(option(page, 'Klasse', 'Sofort')).toHaveAttribute('aria-pressed', 'true');
  await expect(group(page, 'Klasse').locator('[aria-pressed="true"]')).toHaveCount(1);
  for (const n of ['Heute', 'Diese Woche', 'Nicht dringend (ablegen)']) await expect(option(page, 'Klasse', n)).toHaveAttribute('aria-pressed', 'false');
  // autosave: canonical values reach the API
  await expect.poll(() => mock.answers.filter((a) => a.field === 'klasse').map((a) => a.value).pop()).toBe('sofort');
  const save = page.locator('.pk-save[role="status"]');
  await expect(save).toHaveText(/Gespeichert \d\d:\d\d:\d\d/);
  await expect(page.locator('.pk-answers__status')).toHaveText('2 von 3 Angaben offen');
  await expect(entry(page, 'Speiseplan').getByRole('img', { name: /teilweise eingeordnet, 1 von 3/ })).toBeVisible();
  // option order is fixed (codes), labels from the content
  await expect(group(page, 'Nächster Schritt').locator('.pk-option__label')).toHaveText([
    'Unterlagen beim Absender anfordern', 'Zur Kenntnis nehmen und ablegen', 'Selbst bearbeiten',
    'Termin verschieben und Beteiligte informieren', 'An zuständiges Sg weiterleiten',
  ]);
  await option(page, 'Zuständigkeit', 'Keine Bearbeitung erforderlich').click();
  await option(page, 'Nächster Schritt', 'Zur Kenntnis nehmen und ablegen').click();
  await expect(page.locator('.pk-answers__status')).toHaveText('Vollständig');
  await expect(entry(page, 'Speiseplan').getByRole('img', { name: 'vollständig eingeordnet' })).toBeVisible();
  await expect(page.locator('.pk-inbox__count')).toHaveText('1 von 10 eingeordnet');

  // a failed transmission is shown and retried
  mock.failAnswers = true;
  await entry(page, 'Bürostühle').click();
  await option(page, 'Klasse', 'Diese Woche').click();
  await expect(save).toHaveText('Nicht gespeichert – wird erneut versucht', { timeout: 10000 });
  mock.failAnswers = false;
  await expect(save).toHaveText(/Gespeichert \d\d:\d\d:\d\d/, { timeout: 20000 });
  expect(mock.answers.some((a) => a.item && a.field === 'klasse' && a.value === 'diese_woche')).toBe(true);
  expect(errors.filter((e) => !/ERR_INTERNET_DISCONNECTED|Failed to load resource/.test(e))).toEqual([]);
  await ctx.close();
});

test('warning field appears exactly at the threshold and is announced once', async ({ browser }) => {
  const { ctx, page } = await open(browser);
  await page.goto('/');
  // component level: 120 001 ms left -> hidden, 120 000 ms -> shown; later updates keep the node
  const r = await page.evaluate(async () => {
    const { warningField } = await import('/js/views/workplace-ui.js');
    const w = warningField();
    document.body.append(w.el);
    const out = {};
    w.update(120001, 120000, 4, 10);
    out.before = w.el.hidden;
    w.update(120000, 120000, 4, 10);
    out.at = w.el.hidden;
    out.role = w.el.getAttribute('role');
    out.text = w.el.textContent;
    const strong = w.el.querySelector('strong');
    w.update(119000, 120000, 3, 10);
    out.sameNode = strong === w.el.querySelector('strong');
    out.live = strong.getAttribute('aria-live');
    out.text2 = w.el.textContent;
    out.anim = getComputedStyle(w.el).animationName;
    return out;
  });
  expect(r.before).toBe(true);
  expect(r.at).toBe(false);
  expect(r.role).toBe('alert');
  expect(r.text).toBe('Noch 2:00 Minuten Restzeit. 4 von 10 Eingängen sind noch nicht vollständig eingeordnet. Bereits gesetzte Angaben sind gespeichert.');
  expect(r.sameNode).toBe(true);
  expect(r.live).toBe('off');
  expect(r.text2).toContain('Noch 1:59 Minuten Restzeit. 3 von 10');
  expect(r.anim).toBe('none');
  await ctx.close();

  // in the app: part 1 with 2:04 window, warnAt 120 s from the server
  const o = await open(browser, { windows: { 1: 124, 2: 540, 3: 420 }, lateOffset: 62, warnAt: 120, content: withAttachment });
  await startPart1(o.page);
  await expect(o.page.locator('.pk-alert')).toBeHidden();
  expect(await o.page.locator('#countdown').evaluate((el) => getComputedStyle(el).color)).toBe('rgb(255, 255, 255)');
  await expect(o.page.locator('.pk-alert')).toBeVisible({ timeout: 10000 });
  await expect(o.page.locator('.pk-alert')).toContainText('10 von 10 Eingängen');
  expect(await o.page.locator('#countdown').evaluate((el) => getComputedStyle(el).color)).toBe('rgb(255, 210, 122)');
  // no global banner in part 1 (only the field above the message)
  await expect(o.page.locator('.banner--time')).toHaveCount(0);
  expect(await axe(o.page)).toEqual([]);
  await shots(o.page, 'hinweis');
  await o.ctx.close();
});

test('calculator: basic arithmetic, comma, error case', async ({ browser }) => {
  const { ctx, page } = await open(browser);
  await startPart1(page);
  const box = page.locator('.pk-aids > details').nth(1);
  await box.locator('summary').click();
  const calc = box.locator('.calc');
  const press = async (...keys) => { for (const k of keys) await calc.getByRole('button', { name: k, exact: true }).click(); };
  const out = calc.locator('output');
  await expect(out).toHaveAttribute('aria-live', 'polite');
  await expect(calc.getByRole('button', { name: 'Prozent' })).toHaveCount(0);
  await press('1', '2', 'Komma', '5', 'mal', '4', 'gleich');
  await expect(out).toHaveText('50,00');
  await expect(calc.locator('.calc__history')).toHaveText('12,50 × 4,00 =');
  await press('Löschen', '1', 'plus', '2', 'mal', '3', 'gleich'); // in order, no precedence
  await expect(out).toHaveText('9,00');
  await press('Löschen', '7', 'geteilt durch', '0', 'gleich');
  await expect(out).toHaveText('Fehler');
  await press('Löschen', '1', '0', 'minus', '2', 'Komma', '5', 'gleich');
  await expect(out).toHaveText('7,50');
  await press('Rückschritt');
  await ctx.close();
});

test('finish part 1 early: only when complete and after the late message', async ({ browser }) => {
  const { ctx, mock, page, errors } = await open(browser, { windows: { 1: 120, 2: 540, 3: 420 }, lateOffset: 8 });
  await startPart1(page);
  const finish = page.getByRole('button', { name: 'Teil 1 abschließen' });
  await expect(finish).toBeDisabled();
  await expect(page.locator('.pk-finish__hint')).toContainText('Verfügbar, wenn');
  const n = await page.locator('.pk-entry').count();
  for (let i = 0; i < n; i++) {
    await page.locator('.pk-entry').nth(i).click();
    await option(page, 'Klasse', 'Heute').click();
    await option(page, 'Zuständigkeit', 'Sg 3 Personal (eigenes Sg)').click();
    await option(page, 'Nächster Schritt', 'Selbst bearbeiten').click();
  }
  await expect(page.locator('.pk-inbox__count')).toHaveText('10 von 10 eingeordnet');
  // the late message arrives at the bottom of the list with "Neu eingegangen"
  const late = entry(page, 'Eilt: Übersicht Lehrgangsteilnahmen');
  await expect(late).toBeVisible({ timeout: 15000 });
  await expect(late).toContainText('Neu eingegangen');
  await expect(page.locator('.pk-entry').last()).toContainText('Eilt');
  await expect(finish).toBeEnabled();
  await finish.click();
  await expect(page.getByText('Danach können Sie Ihre Antworten in Teil 1 nicht mehr ändern.')).toBeVisible();
  await page.getByRole('button', { name: 'Abbrechen' }).click();
  await expect(finish).toBeFocused();
  await finish.click();
  await page.getByRole('button', { name: 'Ja, Teil 1 abschließen' }).click();
  // explanation of part 2 follows; part 1 is marked done in the header
  await expect(page.getByRole('button', { name: 'Teil 2 starten' })).toBeVisible();
  await expect(page.locator('#progress .progress__step[data-part="1"]')).toHaveClass(/is-done/);
  await expect.poll(() => mock.requests.some((r) => r.path === '/api/part/1/finish')).toBe(true);
  expect(mock.parts['1'].endsAt).toBeLessThan(mock.parts['1'].startedAt + 120000);
  // part 2 can start right away
  await page.getByRole('button', { name: 'Teil 2 starten' }).click();
  await expect(page.getByRole('button', { name: 'Teil 2 abschließen' })).toBeDisabled();
  await expect.poll(() => !!mock.parts['2']).toBe(true);
  expect(errors).toEqual([]);
  await ctx.close();
});

test('keyboard only: order column 1 → 2 → 3, choose and move on', async ({ browser }) => {
  const { ctx, mock, page } = await open(browser);
  await login(page);
  // start part 1 by keyboard
  const start = page.getByRole('button', { name: 'Teil 1 starten' });
  for (let i = 0; i < 40 && !(await start.evaluate((el) => el === document.activeElement)); i++) await page.keyboard.press('Tab');
  await expect(start).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(page.locator('.pk--part')).toBeVisible();

  // walk through all focusable elements once and record their column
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
  expect(cols.length).toBeGreaterThan(10);
  expect([...cols].sort()).toEqual(cols); // never back to an earlier column
  expect(new Set(cols)).toEqual(new Set([1, 2, 3]));

  // choose with the keyboard: focus an entry, Enter, then Tab into the options
  await page.locator('.pk-entry').nth(2).focus();
  await page.keyboard.press('Enter');
  const target = option(page, 'Klasse', 'Sofort');
  for (let i = 0; i < 40 && !(await target.evaluate((el) => el === document.activeElement)); i++) await page.keyboard.press('Tab');
  await expect(target).toBeFocused();
  await page.keyboard.press('Space');
  await expect(target).toHaveAttribute('aria-pressed', 'true');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Enter'); // "Heute"
  await expect(option(page, 'Klasse', 'Heute')).toHaveAttribute('aria-pressed', 'true');
  await expect(target).toHaveAttribute('aria-pressed', 'false');
  await expect.poll(() => mock.answers.length).toBeGreaterThanOrEqual(2);
  // focus ring visible (3 px, #f2a900)
  const ring = await page.evaluate(() => getComputedStyle(document.activeElement).outline);
  expect(ring).toContain('3px');
  expect(ring).toContain('rgb(242, 169, 0)');
  // "Nächster Eingang" by keyboard
  const next = page.locator('.pk-next');
  await next.focus();
  const before = await page.locator('.pk-mail__pos').innerText();
  await page.keyboard.press('Enter');
  await expect(page.locator('.pk-mail__pos')).not.toHaveText(before);
  // details boxes open with the keyboard
  const summary = page.locator('.pk-aids > details').first().locator('summary');
  await summary.focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('.pk-aids > details').first()).toHaveAttribute('open', '');
  await ctx.close();
});

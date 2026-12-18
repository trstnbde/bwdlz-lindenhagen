// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Full rehearsal run against a deployed instance: admin creates a shortened rehearsal
// run, a participant works through explanation pages and parts 1–3 (with reload,
// network loss and the late message), the result is checked in the admin backend.

import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { mkdirSync, writeFileSync } from 'node:fs';

const SHOTS = 'e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });
const SCALE = '0.35'; // 8/9/7 min -> 168/189/147 s, late message after 84 s
const axeReport = [];

async function axe(page, name) {
  const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  axeReport.push({ page: name, violations: r.violations.map((v) => ({ id: v.id, impact: v.impact, nodes: v.nodes.length, help: v.help, targets: v.nodes.map((n) => n.target.join(' ')).slice(0, 5) })) });
}

async function choose(page, groupLegend, optionText) {
  // all parts: toggle buttons with aria-pressed (multiple choice in question 3-1)
  const group = page.locator('.pk-group', { has: page.locator('legend', { hasText: groupLegend }) }).first();
  const b = group.getByRole('button', { name: optionText }).first();
  await b.click();
  await expect(b).toHaveAttribute('aria-pressed', 'true');
}

const step = (page) => page.locator('#progress [aria-current="step"]');

async function noPageScroll(page) {
  return page.evaluate(() => document.scrollingElement.scrollHeight <= window.innerHeight + 1);
}

test('rehearsal run end to end', async ({ browser }, info) => {
  const adminUser = process.env.VFA_ADMIN_USER || 'Testleitung';
  const adminPass = process.env.VFA_ADMIN_PASS || '';
  const ctxOpts = { httpCredentials: info.project.use.httpCredentials, viewport: { width: 1920, height: 1080 }, locale: 'de-DE', timezoneId: 'Europe/Berlin' };

  // ---------------------------------------------------------------- admin
  const adminCtx = await browser.newContext(ctxOpts);
  const a = await adminCtx.newPage();
  a.on('dialog', (d) => d.accept());
  await a.goto('/admin/login');
  await axe(a, 'admin-login');
  await a.fill('#username', adminUser);
  await a.fill('#password', adminPass);
  await a.click('button[type=submit]');
  await expect(a).toHaveURL(/\/admin\/runs/);
  await a.screenshot({ path: `${SHOTS}/admin-runs.png` });
  const reh = a.locator('form[action="/admin/rehearsal"]');
  await reh.locator('input[name=count]').fill('1');
  await reh.locator('input[name=scale]').fill(SCALE);
  await reh.locator('button').click();
  const flash = await a.locator('.flash').innerText();
  const runId = Number(/Probelauf (\d+)/.exec(flash)[1]);
  // never touch the supervisors' own rehearsal run 90
  expect(runId).not.toBe(90);
  const code = (await a.locator('table tbody tr', { hasText: `${runId} (Probelauf)` }).first().locator('th').innerText()).trim();
  expect(code).toMatch(/^\d{3}$/);

  // --------------------------------------------------------- participant
  const pCtx = await browser.newContext({ ...ctxOpts, acceptDownloads: true });
  const p = await pCtx.newPage();
  const downloads = [];
  p.on('console', (m) => { if (m.type() === 'error' || m.type() === 'warning') console.log('[pwa]', m.type(), m.text()); });
  p.on('requestfailed', (r) => console.log('[pwa] request failed', r.url(), r.failure()?.errorText));
  p.on('download', (d) => downloads.push(d));
  await p.goto('/');
  await axe(p, 'pwa-login');
  // before "Lauf starten" the login is refused
  await p.locator('#digit-0').click();
  await p.keyboard.type(code);
  await p.keyboard.press('Enter');
  await expect(p.locator('#login-msg')).toContainText('noch nicht gestartet', { timeout: 30000 });

  // Supervisor starts the run (one step: login and exercise)
  await a.goto(`/admin/live?run=${runId}`);
  await a.locator(`form[action="/admin/runs/${runId}/status"] button`).click();
  await expect(a.locator('[data-live="runStatus"]')).toContainText('läuft');

  await p.reload();
  await p.locator('#digit-0').click();
  await p.keyboard.type(code);
  await p.keyboard.press('Enter');
  await expect(p.locator('form.login')).toContainText(`Lauf ${runId}`, { timeout: 30000 });
  await p.getByRole('button', { name: 'Weiter' }).click();

  // Explanation 1 with the guided tutorial; the automatic start runs from the login
  const start1 = p.getByRole('button', { name: 'Teil 1 starten' });
  await expect(start1).toBeEnabled({ timeout: 15000 });
  await expect(p.locator('.tut')).toBeVisible();
  await expect(p.locator('.brief__status')).toContainText('automatisch');
  await p.keyboard.press('Escape'); // skip the tutorial
  await choose(p, 'Klasse', 'Diese Woche'); // example task works locally
  await p.screenshot({ path: `${SHOTS}/brief-1-1920.png` });
  expect(await noPageScroll(p)).toBe(true);
  await axe(p, 'brief-1');
  for (const [w, h] of [[1440, 900], [1280, 720], [1024, 768], [768, 1024]]) {
    await p.setViewportSize({ width: w, height: h });
    await p.screenshot({ path: `${SHOTS}/brief-1-${w}x${h}.png`, fullPage: true });
  }
  await p.setViewportSize({ width: 1920, height: 1080 });

  await start1.click();

  // ---------------------------------------------------------------- part 1
  await expect(step(p)).toContainText('Postkorb');
  await expect(p.locator('.pk--part')).toBeVisible();
  await expect(p.locator('#countdown')).toBeVisible();
  await expect(p.locator('.pk-entry')).toHaveCount(10);
  // Instructions with the plan of responsibilities: yellow box in column 3, collapsed on load
  const gvp = p.locator('.pk-aids details.pk-box--hint');
  await expect(gvp).not.toHaveAttribute('open', '');
  await gvp.locator('summary').click();
  await expect(gvp).toHaveAttribute('open', '');
  await expect(gvp).toContainText('frei erfunden');
  expect(await gvp.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe('rgb(255, 244, 209)');
  await p.screenshot({ path: `${SHOTS}/teil1-1920.png` });
  expect(await noPageScroll(p)).toBe(true);
  await axe(p, 'teil-1');
  await gvp.locator('summary').click();

  const pkEntry = (text) => p.locator('.pk-entry', { hasText: text });
  await pkEntry('Übersicht Lehrgangsteilnahmen').first().click();
  await choose(p, 'Klasse', 'Diese Woche');
  await choose(p, 'Zuständigkeit', 'Sg 3 Personal');
  await choose(p, 'Nächster Schritt', 'Selbst bearbeiten');
  await expect(pkEntry('Übersicht Lehrgangsteilnahmen').first().getByRole('img', { name: 'vollständig eingeordnet' })).toBeVisible();

  // Reload in the middle of the part: time and answers stay
  const before = await p.locator('#countdown').innerText();
  await p.reload();
  await expect(p.locator('.pk--part')).toBeVisible();
  const after = await p.locator('#countdown').innerText();
  expect(after <= before).toBe(true);
  await expect(pkEntry('Übersicht Lehrgangsteilnahmen').first().getByRole('img', { name: 'vollständig eingeordnet' })).toBeVisible();

  // Network loss: answers are kept and synchronised later
  await pCtx.setOffline(true);
  await pkEntry('Heizung im Schulungsraum').click();
  await choose(p, 'Klasse', 'Heute');
  await choose(p, 'Zuständigkeit', 'Sg 2 Infrastruktur');
  await choose(p, 'Nächster Schritt', 'An zuständiges Sg weiterleiten');
  await expect(p.locator('.pk-save')).toHaveText('Nicht gespeichert – wird erneut versucht', { timeout: 20000 });
  await pCtx.setOffline(false);
  await p.evaluate(() => window.dispatchEvent(new Event('online')));
  await expect(p.locator('.pk-save')).toHaveText(/Gespeichert \d\d:\d\d:\d\d/, { timeout: 30000 });

  // All other entries: "Ablegen" / "Keine Bearbeitung erforderlich" / "Zur Kenntnis nehmen und ablegen"
  for (const subject of ['Rechnung Nr. 2026-1184', 'Antrag auf Fahrkostenerstattung', 'Bürostühle', 'Speiseplan', 'Vorstellungsgespräch', 'Kein Dienstlaptop', 'Größerer Raum', 'Schriftverkehr']) {
    await pkEntry(subject).click();
    await choose(p, 'Klasse', 'Nicht dringend (ablegen)');
    await choose(p, 'Zuständigkeit', 'Keine Bearbeitung erforderlich');
    await choose(p, 'Nächster Schritt', 'Zur Kenntnis nehmen und ablegen');
  }
  await expect(p.locator('.pk-inbox__count')).toHaveText('10 von 10 eingeordnet');
  // complete, but the late message has not arrived yet: finishing is not possible
  const finish1 = p.getByRole('button', { name: 'Teil 1 abschließen' });
  if (!(await pkEntry('Eilt:').count())) await expect(finish1).toBeDisabled();
  // Live status: answered in percent, no "Ausstehend" any more
  await a.reload();
  const tile = a.locator(`[data-code="${code}"]`);
  await expect(tile).toContainText(/Beantwortet\s*\d+ %/);
  await expect(tile).not.toContainText("Ausstehend");
  // 2-minute warning: red field above the message
  await expect(p.locator('.pk-alert')).toBeVisible({ timeout: 60000 });
  expect(await p.locator('.pk-alert').evaluate((el) => getComputedStyle(el).backgroundColor)).toBe('rgb(253, 236, 236)');
  await expect(p.locator('.pk-alert')).toHaveAttribute('role', 'alert');

  // Late message after 50 % of the window
  const late = pkEntry('Eilt: Übersicht Lehrgangsteilnahmen');
  await expect(late).toBeVisible({ timeout: 90000 });
  await expect(late).toContainText('Neu eingegangen');
  await late.click();
  await expect(p.locator('.pk-answers .note')).toBeVisible();
  await pkEntry('Übersicht Lehrgangsteilnahmen').first().click();
  await choose(p, 'Klasse', 'Heute');
  await expect(p.locator('.pk-save')).toHaveText(/Gespeichert/, { timeout: 30000 });

  // Finish part 1 early (all complete, late message arrived)
  await expect(finish1).toBeEnabled();
  await finish1.click();
  await p.getByRole('button', { name: 'Ja, Teil 1 abschließen' }).click();

  // ---------------------------------------------------------------- part 2
  const start2 = p.getByRole('button', { name: 'Teil 2 starten' });
  await expect(start2).toBeVisible({ timeout: 10000 });
  await p.screenshot({ path: `${SHOTS}/brief-2-1920.png` });
  await axe(p, 'brief-2');
  await start2.click();
  await expect(step(p)).toContainText('Antragsbearbeitung');
  await expect(p.locator('.pk--p2')).toBeVisible();
  await expect(p.locator('.pk-aids details.pk-box--hint')).toContainText('Richtlinie zur Erstattung von Fahrkosten');
  await expect(p.locator('.pk-entry')).toHaveCount(5);
  await p.locator('.pk-entry', { hasText: 'Fall 1' }).click();
  await choose(p, 'Entscheidung', 'Bewilligen');
  await choose(p, 'Maßgebliche Nummer', 'Nr. 3');
  await choose(p, 'Ausschlaggebende Unterlage', 'Anlage 1');
  await choose(p, 'Erstattungsbetrag', '250,00 €');
  await p.screenshot({ path: `${SHOTS}/teil2-1920.png` });
  expect(await noPageScroll(p)).toBe(true);
  await axe(p, 'teil-2');

  // ---------------------------------------------------------------- part 3
  const start3 = p.getByRole('button', { name: 'Teil 3 starten' });
  await expect(start3).toBeVisible({ timeout: 300000 });
  await p.screenshot({ path: `${SHOTS}/brief-3-1920.png` });
  await start3.click();
  await expect(step(p)).toContainText('Angebotsvergleich');
  await expect(p.locator('.pk--p3')).toBeVisible();
  await expect(p.locator('.pk-aids details.pk-box--hint')).toContainText('Beschaffungsrichtlinie');
  await expect(p.locator('.pk--p3')).not.toContainText('Vorgabe');
  await expect(p.locator('.pk-entry')).toHaveCount(5);
  await p.locator('.pk-entry', { hasText: 'Frage 1' }).click();
  await choose(p, 'Lieferzeit', 'Angebot A');
  await choose(p, 'Lieferzeit', 'Angebot B');
  await choose(p, 'Lieferzeit', 'Angebot D');
  await p.locator('.pk-entry', { hasText: 'Frage 5' }).click();
  await choose(p, 'Zuschlag', 'Angebot B');
  // calculator: 12 × 42,50 = 510,00
  await p.locator('.pk-aids summary', { hasText: 'Taschenrechner' }).click();
  await p.locator('.calc').click();
  await p.keyboard.type('12*42,5=');
  await expect(p.locator('.calc__display')).toHaveText('510,00');
  await p.screenshot({ path: `${SHOTS}/teil3-1920.png` });
  expect(await noPageScroll(p)).toBe(true);
  await axe(p, 'teil-3');

  // ---------------------------------------------------------------- done
  await expect(p.locator('.done__text')).toBeVisible({ timeout: 300000 });
  await expect(p.locator('.done')).toContainText('Übung abgeschlossen');
  await expect(p.locator('.done')).not.toContainText('Punkte');
  await expect(p.locator('.done [role=status]')).toContainText('gespeichert', { timeout: 30000 });
  await p.screenshot({ path: `${SHOTS}/done.png` });
  expect(downloads.length).toBe(1);
  expect(downloads[0].suggestedFilename()).toMatch(new RegExp(`^antworten_${code}_\\d{4}-\\d{2}-\\d{2}_lauf${runId}\\.pdf$`));
  await downloads[0].saveAs(`${SHOTS}/${downloads[0].suggestedFilename()}`);

  // "Neu starten" leads back to the login page for the next candidate
  const restart = p.getByRole('button', { name: 'Neu starten' });
  await expect(restart).toBeVisible({ timeout: 30000 });
  await axe(p, 'done');
  await restart.click();
  await expect(p.locator('form.login h1')).toHaveText('Anmeldung');
  await expect(p.locator('#id-badge')).toBeHidden();

  // ------------------------------------------------------- admin results
  // Expected: part 1 = 8 (Übersicht, final "Heute" = 6 + 1 + 1) + 3 (Heizung) + 3 (the filled-in rest) = 14 (40 %),
  // part 2 = 3 + 2 + 1 + 5 = 11 (28 %), part 3 = 6 + 6 = 12 (48 %), total 37 (37 %)
  await expect.poll(async () => {
    await a.goto(`/admin/results?run=${runId}`);
    return (await a.locator('table tbody tr', { hasText: code }).first().innerText()).replace(/\s+/g, ' ');
  }, { timeout: 30000 }).toContain('40 % 14/35 28 % 11/40 48 % 12/25 37 % 37/100');
  await a.screenshot({ path: `${SHOTS}/admin-results.png` });
  await expect(a.locator('table tbody tr', { hasText: code }).first()).toContainText('übereinstimmend');
  await a.goto('/admin/solution/A');
  await axe(a, 'admin-solution');
  await a.goto('/admin/settings');
  await axe(a, 'admin-settings');

  // cleanup: end and delete the rehearsal run
  await a.goto(`/admin/live?run=${runId}`);
  await a.locator(`form[action="/admin/runs/${runId}/status"] button`).click();
  await expect(a.locator('[data-live="runStatus"]')).toContainText('beendet');
  await a.goto('/admin/runs');
  await a.locator(`details:has(form[action="/admin/runs/${runId}/delete"]) summary`).click();
  await a.locator(`form[action="/admin/runs/${runId}/delete"] button`).click();
  await expect(a.locator('.flash')).toContainText('gelöscht');

  writeFileSync(`${SHOTS}/axe.json`, JSON.stringify(axeReport, null, 2));
  const serious = axeReport.flatMap((r) => r.violations.map((v) => ({ page: r.page, ...v })));
  console.log('axe violations:', JSON.stringify(serious, null, 1));
  expect(serious).toEqual([]);
});

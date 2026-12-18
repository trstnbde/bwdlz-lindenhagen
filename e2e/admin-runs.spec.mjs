// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Admin: add a regular run, draw an ID for it, delete it again; a run whose
// participants have started cannot be deleted.

import { test, expect } from '@playwright/test';

test('add and delete runs', async ({ browser }, info) => {
  const ctx = await browser.newContext({ httpCredentials: info.project.use.httpCredentials, viewport: { width: 1920, height: 1080 }, locale: 'de-DE', timezoneId: 'Europe/Berlin' });
  const a = await ctx.newPage();
  a.on('dialog', (d) => d.accept());
  await a.goto('/admin/login');
  await a.fill('#username', process.env.VFA_ADMIN_USER || 'Testleitung');
  await a.fill('#password', process.env.VFA_ADMIN_PASS || '');
  await a.click('button[type=submit]');
  await expect(a).toHaveURL(/\/admin\/runs/);

  // add a run on 24.12.2026 09:10, variant C
  const form = a.locator('form[action="/admin/runs"]');
  await form.locator('input[name=date]').fill('2026-12-24');
  await form.locator('input[name=time]').fill('09:10');
  await form.locator('label', { hasText: 'C' }).locator('input').check();
  await form.locator('button').click();
  const flash = await a.locator('.flash').innerText();
  expect(flash).toMatch(/Lauf \d+ angelegt/);
  const runId = Number(/Lauf (\d+)/.exec(flash)[1]);
  const row = a.locator('table tbody tr', { has: a.locator('th', { hasText: `Lauf ${runId}` }) }).first();
  await expect(row).toContainText('24.12.2026');
  await expect(row).toContainText('09:10');
  await expect(row).toContainText('C');

  // drawing IDs for this run only (the other runs stay untouched)
  await a.goto('/admin/ids');
  await a.locator('form[action="/admin/ids/draw"] select[name=run]').selectOption(String(runId));
  await a.locator('form[action="/admin/ids/draw"] input[name=per_run]').fill('1');
  await a.locator('form[action="/admin/ids/draw"] button').click();
  await expect(a.locator('table tbody tr', { hasText: '' }).filter({ has: a.locator(`select option[selected][value="${runId}"]`) })).toHaveCount(1);

  // delete it again (unused ID is removed with it)
  await a.goto('/admin/runs');
  await a.locator(`details:has(form[action="/admin/runs/${runId}/delete"]) summary`).click();
  await a.locator(`form[action="/admin/runs/${runId}/delete"] button`).click();
  await expect(a.locator('.flash')).toContainText(`Lauf ${runId} gelöscht`);
  await expect(a.locator(`form[action="/admin/runs/${runId}/delete"]`)).toHaveCount(0);
});

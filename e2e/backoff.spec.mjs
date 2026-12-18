// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Regression test for the request storm seen in the server logs (17.11.2026, 22:33):
// a part start answered with 409 was retried every ~0.5–1 s forever. With the fix the
// upload queue backs off exponentially (max. 10 s), also while the user keeps answering.

import { test, expect } from '@playwright/test';

test('a deferred job does not hammer the server', async ({ browser }, info) => {
  const ctxOpts = { httpCredentials: info.project.use.httpCredentials, viewport: { width: 1920, height: 1080 }, locale: 'de-DE', timezoneId: 'Europe/Berlin' };
  const adminCtx = await browser.newContext(ctxOpts);
  const a = await adminCtx.newPage();
  a.on('dialog', (d) => d.accept());
  await a.goto('/admin/login');
  await a.fill('#username', process.env.VFA_ADMIN_USER || 'Testleitung');
  await a.fill('#password', process.env.VFA_ADMIN_PASS || '');
  await a.click('button[type=submit]');
  const reh = a.locator('form[action="/admin/rehearsal"]');
  await reh.locator('input[name=count]').fill('1');
  await reh.locator('input[name=scale]').fill('1');
  await reh.locator('button').click();
  const runId = Number(/Probelauf (\d+)/.exec(await a.locator('.flash').innerText())[1]);
  expect(runId).not.toBe(90); // never touch the supervisors' own rehearsal run 90
  const code = (await a.locator('table tbody tr', { hasText: `${runId} (Probelauf)` }).first().locator('th').innerText()).trim();

  const pCtx = await browser.newContext(ctxOpts);
  const p = await pCtx.newPage();
  let startCalls = 0;
  let runStatusCalls = 0;
  // The server keeps saying "not yet" for every part start.
  await p.route('**/api/part/*/start', async (route) => {
    startCalls += 1;
    await route.fulfill({ status: 409, contentType: 'application/json', body: JSON.stringify({ error: 'run_not_started', message: 'test' }) });
  });
  p.on('request', (r) => { if (r.url().includes('/api/run-status')) runStatusCalls += 1; });

  await p.goto('/');
  await p.locator('#digit-0').click();
  await p.keyboard.type(code);
  await p.keyboard.press('Enter');
  await p.getByRole('button', { name: 'Weiter' }).click();
  await a.goto(`/admin/live?run=${runId}`);
  await a.locator(`form[action="/admin/runs/${runId}/status"] button`).click();
  const start1 = p.getByRole('button', { name: 'Teil 1 starten' });
  await expect(start1).toBeEnabled({ timeout: 15000 });
  await start1.click();
  await expect(p.locator('.pk--part')).toBeVisible();

  // 40 s with a click every 2 s (each click used to trigger an immediate retry)
  startCalls = 0;
  runStatusCalls = 0;
  const items = p.locator('.pk-entry');
  for (let i = 0; i < 20; i++) {
    await items.nth(i % 10).click();
    await p.locator('.pk-group').first().locator('.pk-option').nth(i % 4).click();
    await p.waitForTimeout(2000);
  }
  console.log(`part start requests in 40 s: ${startCalls}, run-status: ${runStatusCalls}`);
  // backoff 2, 4, 8, 10, 10, … s => at most ~7 attempts in 40 s (was ~40–80 before the fix)
  expect(startCalls).toBeLessThanOrEqual(8);
  expect(runStatusCalls).toBeLessThanOrEqual(6); // heartbeat every 10 s

  // cleanup
  await a.goto(`/admin/live?run=${runId}`);
  await a.locator(`form[action="/admin/runs/${runId}/status"] button`).click();
  await a.goto('/admin/runs');
  await a.locator(`details:has(form[action="/admin/runs/${runId}/delete"]) summary`).click();
  await a.locator(`form[action="/admin/runs/${runId}/delete"] button`).click();
  await expect(a.locator('.flash')).toContainText('gelöscht');
});

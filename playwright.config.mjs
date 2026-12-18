// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// E2E: most specs run against an in-memory API stand-in (e2e/mock-api.mjs) and need no server.
// Specs against a running instance (full-run, admin-runs, backoff, offline) use VFA_BASE_URL
// (default http://localhost:8080, e.g. php -S localhost:8080 -t public public/index.php).
// Environment: VFA_BASIC_USER, VFA_BASIC_PASS (only if the optional directory protection is on),
// VFA_ADMIN_USER, VFA_ADMIN_PASS (admin with role testleitung). Optional: VFA_BASE_URL.

import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: './e2e',
  testMatch: /.*\.spec\.mjs/,
  timeout: 15 * 60 * 1000,
  workers: 1,
  reporter: [['list']],
  use: {
    baseURL: process.env.VFA_BASE_URL || 'http://localhost:8080',
    channel: process.env.VFA_BROWSER_CHANNEL || 'chrome',
    viewport: { width: 1920, height: 1080 },
    httpCredentials: { username: process.env.VFA_BASIC_USER || '', password: process.env.VFA_BASIC_PASS || '' },
    trace: 'off',
    locale: 'de-DE',
    timezoneId: 'Europe/Berlin',
  },
});

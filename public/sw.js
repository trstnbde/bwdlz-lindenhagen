// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Hand-written service worker. Caches only the static app shell.
// /api/* and /admin/* are never cached. Increase VERSION on every deployment.

const VERSION = 'vfa-20261218-201957';
const ASSETS = [
  '/',
  '/app.html',
  '/manifest.webmanifest',
  '/icon.svg',
  '/css/app.css',
  '/fonts/SourceSans3-Regular.ttf',
  '/fonts/SourceSans3-Semibold.ttf',
  '/fonts/NotoSans-wdth-wght-latin.woff2',
  '/lib/idb/idb.js',
  '/lib/pdf-lib/pdf-lib.min.js',
  '/lib/fontkit/fontkit.umd.min.js',
  '/js/app.js',
  '/js/api.js',
  '/js/calculator.js',
  '/js/db.js',
  '/js/dom.js',
  '/js/handcode.js',
  '/js/hash.js',
  '/js/icons.js',
  '/js/idcheck.js',
  '/js/markdown.js',
  '/js/pdf.js',
  '/js/schema.js',
  '/js/shuffle.js',
  '/js/sync.js',
  '/js/tutorial.js',
  '/js/ui.js',
  '/js/i18n/de.js',
  '/js/views/antrag.js',
  '/js/views/common.js',
  '/js/views/done.js',
  '/js/views/login.js',
  '/js/views/postkorb.js',
  '/js/views/workplace-ui.js',
  '/js/views/brief.js',
  '/js/views/offline-setup.js',
  '/js/views/vergleich.js',
  '/js/views/workplace.js',
];

/** Pre-cache with at most 4 parallel requests; 'no-cache' revalidates (cheap 304) instead of re-downloading. */
async function precache() {
  const cache = await caches.open(VERSION);
  const queue = [...ASSETS];
  const worker = async () => {
    while (queue.length > 0) {
      const url = queue.shift();
      const res = await fetch(new Request(url, { cache: 'no-cache', credentials: 'same-origin' }));
      if (!res.ok) throw new Error(`precache ${url}: ${res.status}`);
      await cache.put(url, res);
    }
  };
  await Promise.all([worker(), worker(), worker(), worker()]);
}

self.addEventListener('install', (event) => {
  event.waitUntil(precache().then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim()),
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== self.location.origin) return;
  // Dynamic paths: always network, never cached.
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/admin')) return;
  if (req.mode === 'navigate') {
    event.respondWith(
      caches.match('/app.html').then((cached) => cached || fetch(req)),
    );
    return;
  }
  event.respondWith(
    caches.match(req, { ignoreSearch: true }).then((cached) => cached || fetch(req)),
  );
});

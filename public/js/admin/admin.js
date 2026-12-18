// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Progressive enhancement for the admin backend: confirmations, sorting, live polling.

function onReady(fn) {
  if (document.readyState !== 'loading') fn();
  else document.addEventListener('DOMContentLoaded', fn);
}

function confirmations() {
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form instanceof HTMLFormElement && form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
      e.preventDefault();
    }
  });
  for (const el of document.querySelectorAll('[data-autosubmit]')) {
    el.addEventListener('change', () => el.form?.submit());
  }
  for (const el of document.querySelectorAll('[data-print]')) {
    el.addEventListener('click', () => window.print());
  }
}

function sortable() {
  for (const table of document.querySelectorAll('table[data-sortable]')) {
    const heads = [...table.tHead.rows[0].cells];
    heads.forEach((th, col) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'sort';
      btn.textContent = th.textContent;
      th.textContent = '';
      th.append(btn);
      th.setAttribute('aria-sort', 'none');
      btn.addEventListener('click', () => {
        const dir = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
        heads.forEach((h) => h.setAttribute('aria-sort', 'none'));
        th.setAttribute('aria-sort', dir);
        const num = th.dataset.type === 'num';
        const rows = [...table.tBodies[0].rows];
        rows.sort((a, b) => {
          const x = a.cells[col].textContent.trim();
          const y = b.cells[col].textContent.trim();
          let r;
          if (num) r = (parseFloat(x.replace(',', '.')) || -1) - (parseFloat(y.replace(',', '.')) || -1);
          else r = x.localeCompare(y, 'de', { numeric: true });
          return dir === 'ascending' ? r : -r;
        });
        table.tBodies[0].append(...rows);
      });
    });
  }
}

function fmt(s) {
  if (s === null || s === undefined) return '–';
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

function live() {
  const root = document.getElementById('live');
  if (!root) return;
  const run = root.dataset.run;
  const i18n = JSON.parse(root.dataset.i18n || '{}');
  const set = (el, v) => {
    if (el && el.textContent !== String(v)) el.textContent = String(v);
  };
  async function poll() {
    timer = null;
    try {
      const res = await fetch(`/admin/api/live?run=${encodeURIComponent(run)}`, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      if (res.status === 401) {
        window.location.href = '/admin/login';
        return;
      }
      const data = await res.json();
      set(root.querySelector('[data-live="serverTime"]'), data.serverTime);
      set(root.querySelector('[data-live="startedAt"]'), data.run.startedAt || '–');
      const rs = root.querySelector('[data-live="runStatus"]');
      set(rs, i18n.rstatus?.[data.run.status] || data.run.status);
      if (rs) rs.className = `status status--${data.run.status}`;
      for (const c of data.candidates) {
        const tile = root.querySelector(`[data-code="${c.code}"]`);
        if (!tile) continue;
        const f = (n) => tile.querySelector(`[data-f="${n}"]`);
        set(f('status'), i18n.cstatus?.[c.status] || c.status);
        set(f('seat'), c.seat ? i18n.seatActive : i18n.seatFree);
        set(f('part'), c.part || '–');
        set(f('remaining'), fmt(c.remaining));
        set(f('answered'), `${c.answered} %`);
        set(f('lastSeen'), c.lastSeen || '–');
        set(f('lastSync'), c.lastSync || '–');
        const stale = c.seat && c.status !== 'abgeschlossen' && c.lastSeenAgo !== null && c.lastSeenAgo > 30;
        f('stale').hidden = !stale;
        tile.classList.toggle('tile--stale', stale);
        tile.classList.toggle('tile--done', c.status === 'abgeschlossen');
      }
      failures = 0;
    } catch {
      // keep last state; retry with growing delay
      failures += 1;
    }
    schedule();
  }
  let failures = 0;
  let timer = null;
  function schedule() {
    if (timer) clearTimeout(timer);
    timer = null;
    // Hidden tabs do not poll at all; errors back off up to 30 s.
    if (document.hidden) return;
    const delay = Math.min(3000 * 2 ** failures, 30000);
    timer = setTimeout(poll, delay);
  }
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && !timer) poll();
    else if (document.hidden && timer) {
      clearTimeout(timer);
      timer = null;
    }
  });
  schedule();
}

onReady(() => {
  confirmations();
  sortable();
  live();
});

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Markdown subset without HTML pass-through: paragraphs, line breaks, lists (- / 1.),
// tables (| a | b |) and **bold**. Output is built with DOM nodes only.

import { h } from './dom.js';

function inline(text) {
  const out = [];
  const parts = text.split(/(\*\*[^*]+\*\*)/g);
  for (const p of parts) {
    if (p === '') continue;
    if (p.startsWith('**') && p.endsWith('**') && p.length > 4) out.push(h('strong', {}, p.slice(2, -2)));
    else out.push(p);
  }
  return out;
}

function inlineLines(lines) {
  const out = [];
  lines.forEach((l, i) => {
    if (i > 0) out.push(h('br'));
    out.push(...inline(l));
  });
  return out;
}

function splitRow(line) {
  let s = line.trim();
  if (s.startsWith('|')) s = s.slice(1);
  if (s.endsWith('|')) s = s.slice(0, -1);
  return s.split('|').map((c) => c.trim());
}

function table(lines) {
  const rows = lines.map(splitRow);
  const head = rows[0];
  const hasSep = rows[1] && rows[1].every((c) => /^:?-{2,}:?$/.test(c));
  const body = rows.slice(hasSep ? 2 : 1);
  return h('div', { class: 'md-table' },
    h('table', {},
      h('thead', {}, h('tr', {}, head.map((c) => h('th', { scope: 'col' }, inline(c))))),
      h('tbody', {}, body.map((r) => h('tr', {}, r.map((c, i) => (i === 0 ? h('th', { scope: 'row' }, inline(c)) : h('td', {}, inline(c))))))),
    ),
  );
}

/** Render markdown text to a DocumentFragment. */
export function md(text) {
  const frag = document.createDocumentFragment();
  const blocks = String(text || '').replace(/\r\n/g, '\n').split(/\n{2,}/);
  for (const block of blocks) {
    const lines = block.split('\n').filter((l) => l.trim() !== '');
    if (lines.length === 0) continue;
    if (lines.every((l) => l.trim().startsWith('|'))) {
      frag.append(table(lines));
    } else if (lines.every((l) => /^\s*[-*]\s+/.test(l))) {
      frag.append(h('ul', {}, lines.map((l) => h('li', {}, inline(l.replace(/^\s*[-*]\s+/, ''))))));
    } else if (lines.every((l) => /^\s*\d+\.\s+/.test(l))) {
      frag.append(h('ol', {}, lines.map((l) => h('li', {}, inline(l.replace(/^\s*\d+\.\s+/, ''))))));
    } else {
      frag.append(h('p', {}, inlineLines(lines)));
    }
  }
  return frag;
}

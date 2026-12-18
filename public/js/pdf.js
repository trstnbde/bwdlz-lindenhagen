// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Answer protocol PDF, generated offline in the browser with pdf-lib + fontkit.
// Contains answers as text in canonical order; never points or correct answers.

import { t } from './i18n/de.js';
import { answerFields, options, fieldLabel, partOf, isMulti } from './schema.js';
import { formatTime } from './ui.js';

function loadScript(src) {
  return new Promise((resolve, reject) => {
    if (document.querySelector(`script[data-src="${src}"]`)) {
      resolve();
      return;
    }
    const s = document.createElement('script');
    s.src = src;
    s.dataset.src = src;
    s.onload = () => resolve();
    s.onerror = () => reject(new Error(`load ${src}`));
    document.head.append(s);
  });
}

export async function loadPdfLibs() {
  await loadScript('/lib/pdf-lib/pdf-lib.min.js');
  await loadScript('/lib/fontkit/fontkit.umd.min.js');
  return { PDFLib: window.PDFLib, fontkit: window.fontkit };
}

function itemTitle(content, item) {
  const msg = content.teil1.messages.find((m) => m.id === item);
  if (msg) return msg.subject;
  const c = content.teil2.cases.find((x) => x.id === item);
  if (c) return c.title;
  const q = content.teil3.questions.find((x) => x.id === item);
  if (q) return q.text;
  return item;
}

export function answerText(content, item, field, value) {
  if (value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)) return t('pdfNoAnswer');
  const opts = options(content, item, field);
  const label = (v) => opts.find((o) => o.value === v)?.label ?? v;
  if (Array.isArray(value)) {
    // canonical option order
    return opts.filter((o) => value.includes(o.value)).map((o) => o.label).join(', ') || value.map(label).join(', ');
  }
  return label(value);
}

/**
 * @param {{content:any, session:any, parts:any, answers:Record<string,Record<string,any>>, hash:string, handCode?:string}} d
 * @returns {Promise<Uint8Array>}
 */
export async function buildPdf(d) {
  const { PDFLib, fontkit } = await loadPdfLibs();
  const { PDFDocument, rgb } = PDFLib;
  const doc = await PDFDocument.create();
  doc.registerFontkit(fontkit);
  const [regBytes, boldBytes] = await Promise.all([
    fetch('/fonts/SourceSans3-Regular.ttf').then((r) => r.arrayBuffer()),
    fetch('/fonts/SourceSans3-Semibold.ttf').then((r) => r.arrayBuffer()),
  ]);
  const font = await doc.embedFont(regBytes, { subset: true });
  const bold = await doc.embedFont(boldBytes, { subset: true });
  doc.setTitle(`${t('pdfTitle')} – ${t('pdfId')} ${d.session.code}`);
  doc.setCreator('Praktische Übung VFA');
  doc.setProducer('pdf-lib');

  const W = 595.28;
  const H = 841.89;
  const M = 36;
  const GAP = 14; // gap between the two columns
  const COL = (W - 2 * M - GAP) / 2;
  const FOOT = M + 24; // content ends above the footer
  const ink = rgb(0.1, 0.12, 0.16);
  const muted = rgb(0.35, 0.38, 0.42);
  const rule = rgb(0.75, 0.78, 0.82);

  function wrap(text, f, size, width) {
    const words = String(text).split(/\s+/);
    const lines = [];
    let line = '';
    for (const w of words) {
      const test = line ? `${line} ${w}` : w;
      if (f.widthOfTextAtSize(test, size) > width && line) {
        lines.push(line);
        line = w;
      } else line = test;
    }
    if (line) lines.push(line);
    return lines;
  }
  /** Keeps at most n lines; the last one ends with an ellipsis when text was cut. */
  function clamp(lines, n, f, size, width) {
    if (lines.length <= n) return lines;
    const out = lines.slice(0, n);
    let last = out[n - 1];
    while (last.length > 1 && f.widthOfTextAtSize(`${last}…`, size) > width) last = last.slice(0, -1);
    out[n - 1] = `${last}…`;
    return out;
  }

  // ------------------------------------------------------------ content model
  const fields = answerFields();
  const answerOf = (item, f) => d.answers?.[item]?.[f]?.value ?? d.answers?.[item]?.[f] ?? null;
  const parts = ['1', '2', '3'].map((part) => {
    const items = Object.entries(fields).filter(([item]) => partOf(item) === part).map(([item, names]) => ({
      item,
      title: itemTitle(d.content, item),
      rows: names.map((f) => {
        const label = partOf(item) === '3' ? (isMulti(item, f) ? t('pdfMulti') : t('pdfAnswer')) : fieldLabel(d.content, item, f);
        const value = answerOf(item, f);
        return { label, text: answerText(d.content, item, f, value), empty: value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0) };
      }),
    }));
    return { part, items, p: d.parts[part] };
  });

  /** Lines of an item block at a font size: bold title (at most two lines), then one entry per field. */
  function blockOf(it, size) {
    const lead = size * 1.22;
    const title = clamp(wrap(`${it.item} – ${it.title}`, bold, size, COL), 2, bold, size, COL);
    const rows = it.rows.map((r) => {
      const prefix = `${r.label}: `;
      const pw = font.widthOfTextAtSize(prefix, size);
      const body = wrap(r.text, font, size, COL - 10 - pw);
      return { prefix, pw, body, empty: r.empty };
    });
    const lines = title.length + rows.reduce((n, r) => n + r.body.length, 0);
    return { it, title, rows, lead, height: lines * lead + size * 0.5 };
  }

  /** Splits the items of a part into a left and a right column (same height as far as possible). */
  function columns(items, size) {
    const blocks = items.map((it) => blockOf(it, size));
    let best = null;
    for (let k = 1; k < blocks.length; k++) {
      const left = blocks.slice(0, k);
      const right = blocks.slice(k);
      const h = Math.max(left.reduce((a, b) => a + b.height, 0), right.reduce((a, b) => a + b.height, 0));
      if (best === null || h < best.h) best = { left, right, h };
    }
    return best || { left: blocks, right: [], h: blocks.reduce((a, b) => a + b.height, 0) };
  }

  /** Height of everything below the header at a font size. */
  function bodyHeight(size) {
    let h = 0;
    for (const pt of parts) {
      h += size * 2.4 + columns(pt.items, size).h + size * 0.6;
      if (pt.part === '1' && pt.p?.lateAt) h += size * 1.4;
    }
    return h;
  }

  // ------------------------------------------------------------------ header
  const pages = [];
  let page = doc.addPage([W, H]);
  pages.push(page);
  let y = H - M;
  const run = d.session.run;
  const runLabel = run.id === 'audit' ? t('offlineRunAudit') : run.id;
  page.drawText(t('pdfTitle'), { x: M, y: y - 15, size: 15, font: bold, color: ink });
  const codeParts = d.handCode ? d.handCode.split('-') : [];
  if (codeParts.length) {
    // hand-evaluation code on the right of the title (only ambiguity-free characters, case matters)
    const codeText = codeParts.join(' ');
    const cw = bold.widthOfTextAtSize(codeText, 11);
    page.drawText(t('pdfCode'), { x: W - M - cw, y: y - 8, size: 7.5, font, color: muted });
    page.drawText(codeText, { x: W - M - cw, y: y - 19, size: 11, font: bold, color: ink });
  }
  y -= 24;
  page.drawText(`${t('pdfId')}: ${d.session.code}    ${t('pdfDate')}: ${run.date}    ${t('pdfRun')}: ${runLabel}    ${t('pdfVariant')}: ${d.session.variant}`, { x: M, y: y - 10, size: 10, font, color: ink });
  y -= 15;
  for (const note of [d.session.offline ? t('pdfOffline') : null, d.session.untimed ? t('pdfUntimed') : null]) {
    if (!note) continue;
    for (const line of wrap(note, bold, 8, W - 2 * M)) {
      page.drawText(line, { x: M, y: y - 8, size: 8, font: bold, color: muted });
      y -= 10;
    }
  }
  y -= 4;

  // ------------------------------------------------- font size that fits one page
  const room = y - FOOT;
  let size = 9;
  while (size > 7 && bodyHeight(size) > room) size -= 0.5;

  // -------------------------------------------------------------------- body
  function newPage() {
    page = doc.addPage([W, H]);
    pages.push(page);
    y = H - M;
  }
  for (const pt of parts) {
    const cols = columns(pt.items, size);
    // an overflow (only if even the smallest size does not fit) continues on a follow-up page
    if (y - (size * 2.4 + cols.h) < FOOT && pages.length === 1 && bodyHeight(size) > room) newPage();
    const head = t('pdfPart', { part: pt.part, name: t(`parts.${pt.part}`) });
    page.drawText(head, { x: M, y: y - size - 3, size: size + 2, font: bold, color: ink });
    const times = `${t('pdfStart')}: ${pt.p?.startedAt ? formatTime(pt.p.startedAt) : '–'}   ${t('pdfEnd')}: ${pt.p?.endsAt && Number.isFinite(pt.p.endsAt) ? formatTime(pt.p.endsAt) : '–'}`;
    const tw = font.widthOfTextAtSize(times, size - 0.5);
    page.drawText(times, { x: W - M - tw, y: y - size - 3, size: size - 0.5, font, color: muted });
    y -= size * 1.9;
    page.drawLine({ start: { x: M, y }, end: { x: W - M, y }, thickness: 0.6, color: rule });
    y -= size * 0.5;
    const top = y;
    [cols.left, cols.right].forEach((blocks, ci) => {
      let cy = top;
      const x = M + ci * (COL + GAP);
      for (const b of blocks) {
        for (const line of b.title) {
          page.drawText(line, { x, y: cy - size, size, font: bold, color: ink });
          cy -= b.lead;
        }
        for (const r of b.rows) {
          page.drawText(r.prefix, { x: x + 8, y: cy - size, size, font, color: muted });
          r.body.forEach((line, i) => {
            page.drawText(line, { x: x + 8 + r.pw, y: cy - size - i * b.lead, size, font, color: r.empty ? muted : ink });
          });
          cy -= r.body.length * b.lead;
        }
        cy -= size * 0.5;
      }
    });
    y = top - cols.h - size * 0.1;
    if (pt.part === '1' && pt.p?.lateAt) {
      page.drawText(t('pdfLateAt', { time: formatTime(pt.p.lateAt) }), { x: M + 8, y: y - size, size: size - 0.5, font, color: muted });
      y -= size * 1.4;
    }
    y -= size * 0.5;
  }

  const total = pages.length;
  pages.forEach((pg, i) => {
    pg.drawLine({ start: { x: M, y: M + 14 }, end: { x: W - M, y: M + 14 }, thickness: 0.5, color: muted });
    pg.drawText(t('pdfPage', { n: i + 1, total }), { x: M, y: M, size: 8, font, color: muted });
    const hashText = `${t('pdfHash')}: ${d.hash}`;
    const hw = font.widthOfTextAtSize(hashText, 7);
    pg.drawText(hashText, { x: W - M - hw, y: M, size: 7, font, color: muted });
  });
  return doc.save();
}

export function pdfFileName(session) {
  return `antworten_${session.code}_${session.run.isoDate}_lauf${session.run.id}.pdf`;
}

/** Trigger a download (the browser is configured to save without asking). */
export function downloadPdf(bytes, name) {
  const blob = new Blob([bytes], { type: 'application/pdf' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = name;
  document.body.append(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 60000);
}

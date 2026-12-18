// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Building blocks of the layout "Arbeitsplatz" used by all three parts and their explanation pages:
//   column 1  list card (inbox, cases, questions) and "Teil n abschließen"
//   column 2  warning field, card with tabs (mail, documents, offers), answer card
//   column 3  collapsible boxes: instructions with the reference document, calculator, notepad
// All functions return DOM nodes (or small objects with the node and an update function).
// Nothing here stores or transmits data; answers go through the controller (ctx.setAnswer).

import { h, uid } from '../dom.js';
import { t } from '../i18n/de.js';
import { md } from '../markdown.js';
import { icon, OPTION_ICONS } from '../icons.js';
import { calculator } from '../calculator.js';

const filled = (v) => v !== null && v !== undefined && v !== '' && !(Array.isArray(v) && v.length === 0);

/** Number of set fields of an item. */
export function setCount(answers, item, fields) {
  return fields.filter((f) => filled(answers[item]?.[f])).length;
}

// ------------------------------------------------------------------ avatar

/** Dark avatar colours, each with a contrast of at least 4.5:1 to white. */
const AVATAR_COLOURS = ['#0b5cad', '#1e7b45', '#6b3fa0', '#8a3707', '#a4262c', '#005b70'];

/** Up to two initials of a sender ("Leitung Sg 3 Personal" → "LS"). */
export function initials(name) {
  const words = String(name).replace(/[^A-Za-zÄÖÜäöüß0-9 ]/g, ' ').split(/\s+/).filter(Boolean);
  return ((words[0]?.[0] || '') + (words[1]?.[0] || '')).toUpperCase() || '•';
}

/** Avatar colour derived deterministically from the sender. */
export function avatarColour(name) {
  let hash = 0;
  for (const ch of String(name)) hash = (hash * 31 + ch.charCodeAt(0)) >>> 0;
  return AVATAR_COLOURS[hash % AVATAR_COLOURS.length];
}

function avatar(name) {
  const el = h('span', { class: 'pk-avatar', 'aria-hidden': 'true' }, initials(name));
  el.style.background = avatarColour(name);
  return el;
}

// ------------------------------------------------------------- status icon

/**
 * Status symbol with a text label (never colour alone):
 * open = grey ring · partial = blue ring with the number of set fields · complete = green circle with check.
 * unread/read are used for the late message, which has no answers.
 * @param {'open'|'partial'|'complete'|'unread'|'read'} status
 */
export function statusIcon(status, n = 0, total = 3, keys = 'pk') {
  const labels = {
    open: t('pk.statusOpen'),
    partial: t(`${keys}.statusPartial`, { n, total }),
    complete: t(`${keys}.statusComplete`),
    unread: t('pk.statusUnread'),
    read: t('pk.statusRead'),
  };
  const kind = status === 'unread' ? 'open' : status === 'read' ? 'complete' : status;
  return h('span', { class: `pk-status pk-status--${kind}`, role: 'img', 'aria-label': labels[status] },
    kind === 'partial' ? h('span', { 'aria-hidden': 'true' }, String(n)) : null,
    kind === 'complete' ? icon('check', { size: 14, strokeWidth: 3 }) : null);
}

// --------------------------------------------------------------- list card

/** Entry of a mail list: sender, paper clip, time of receipt, subject. */
export function mailEntryBody(e) {
  return [
    h('span', { class: 'pk-entry__top' },
      h('span', { class: 'pk-entry__from' }, e.from),
      e.attachments?.length ? icon('clip', { size: 16, label: t('pk.hasAttachment'), className: 'pk-entry__clip' }) : null,
      h('span', { class: 'pk-entry__time tabular' }, e.received)),
    h('span', { class: 'pk-entry__subject' }, e.subject),
  ];
}

/** Entry of a question list: small label above, title below (one line each). */
export function simpleEntryBody(e) {
  return [
    e.label ? h('span', { class: 'pk-entry__top' }, h('span', { class: 'pk-entry__from' }, e.label)) : null,
    h('span', { class: 'pk-entry__subject' }, e.title),
  ];
}

/**
 * List card of column 1 with count, progress bar and one button per entry.
 * Entries are updated in place (focus stays); a status symbol is only rebuilt when it changes.
 * @param {{title?:string, countKey?:string, statusKeys?:string, total:number, entries:object[], entryBody?:(e:object)=>Node[],
 *          statusOf:(id:string)=>{status:string,n:number,total?:number}, doneCount:()=>number, onSelect:(id:string)=>void}} o
 *   entries: {id, isNew?:()=>boolean, ...fields used by entryBody}
 */
export function inboxCard(o) {
  const countKey = o.countKey || 'pk.sorted';
  const entryBody = o.entryBody || mailEntryBody;
  const countEl = h('span', { class: 'pk-inbox__count' });
  const bar = h('span', { class: 'pk-progress__bar' });
  const list = h('ul', { class: 'pk-inbox__list' });
  const rows = new Map();
  const titleId = uid('list');
  const card = h('section', { class: 'pk-card pk-inbox', 'aria-labelledby': titleId },
    h('header', { class: 'pk-inbox__head' },
      h('h2', { class: 'pk-card__title', id: titleId }, o.title || t('inbox')),
      countEl),
    h('span', { class: 'pk-progress', 'aria-hidden': 'true' }, bar),
    list);

  function addEntry(e) {
    const status = h('span', { class: 'pk-entry__status' });
    const badge = h('span', { class: 'pk-badge-new' }, t('pk.newBadge'));
    const btn = h('button', { type: 'button', class: 'pk-entry', onclick: () => o.onSelect(e.id) },
      status,
      h('span', { class: 'pk-entry__body' }, ...entryBody(e), badge));
    rows.set(e.id, { btn, status, badge, entry: e, key: '' });
    list.append(h('li', {}, btn));
  }

  function update(selected) {
    const done = o.doneCount();
    countEl.textContent = t(countKey, { n: done, total: o.total });
    bar.style.width = `${Math.round((done / o.total) * 100)}%`;
    for (const [id, r] of rows) {
      const st = o.statusOf(id);
      const key = `${st.status}|${st.n}|${st.total}`;
      if (key !== r.key) {
        r.key = key;
        r.status.replaceChildren(statusIcon(st.status, st.n, st.total, o.statusKeys || 'pk'));
      }
      const isNew = !!r.entry.isNew?.();
      r.badge.hidden = !isNew;
      r.btn.classList.toggle('pk-entry--new', isNew);
      if (id === selected) r.btn.setAttribute('aria-current', 'true');
      else r.btn.removeAttribute('aria-current');
    }
  }

  o.entries.forEach(addEntry);
  return { el: card, addEntry, update };
}

// ------------------------------------------------------- late message notice

/**
 * Prominent, non-modal notice "Neue Nachricht eingegangen" in the lower right corner. It stays until
 * the message is opened or the notice is closed. Announced once through the page announcer.
 * @param {{from:string, subject:string, onOpen:()=>void, onClose?:()=>void, demo?:boolean}} o
 * @returns {{el: HTMLElement, show: () => void, hide: () => void}}
 */
export function lateNotice(o) {
  const titleId = uid('notice');
  const openBtn = h('button', { type: 'button', class: 'btn btn--primary late-notice__open', onclick: () => o.onOpen() }, t('notice.open'));
  const closeBtn = h('button', {
    type: 'button', class: 'late-notice__close', 'aria-label': t('notice.close'), title: t('notice.close'),
    onclick: () => { el.hidden = true; o.onClose?.(); },
  }, icon('close', { size: 20 }));
  const el = h('section', { class: `late-notice${o.demo ? ' late-notice--demo' : ''}`, role: 'region', 'aria-labelledby': titleId, hidden: true },
    h('span', { class: 'late-notice__icon', 'aria-hidden': 'true' }, icon('mail', { size: 32 })),
    h('div', { class: 'late-notice__body' },
      o.demo ? h('p', { class: 'late-notice__demo' }, t('notice.demo')) : null,
      h('h2', { class: 'late-notice__title', id: titleId }, t('notice.title')),
      h('p', { class: 'late-notice__meta' }, h('strong', {}, o.from), ' · ', o.subject),
      h('div', { class: 'late-notice__actions' }, openBtn)),
    closeBtn);
  return {
    el,
    show() {
      el.hidden = false;
    },
    hide() {
      el.hidden = true;
    },
  };
}

// --------------------------------------------------------------- tab card

/**
 * Card in a mail-client look: grey bar with tabs (role=tablist; arrow keys, Home, End), an optional
 * grey text ("Keine Anhänge"), the position "… n von N" with up/down buttons, and the tab panel.
 * A new card always starts on its first tab, so changing the entry resets the view.
 * @param {{label:string, tabsLabel:string, tabs:{id:string,label:string,icon:string,render:()=>Node}[], emptyText?:string|null,
 *          position:string, prevLabel:string, nextLabel:string, onPrev?:(()=>void)|null, onNext?:(()=>void)|null,
 *          exampleNote?:string, className?:string}} o
 * @returns {{el: HTMLElement, select: (id:string, focus?:boolean) => void}}
 */
export function tabCard(o) {
  const base = uid('tabs');
  const tabDefs = o.tabs;
  const tablist = h('div', { class: 'pk-tabs', role: 'tablist', 'aria-label': o.tabsLabel });
  const panel = h('div', { class: 'pk-mail__panel', role: 'tabpanel', tabindex: '0', id: `${base}-panel` });
  const btns = {};

  function select(id, focus = false) {
    for (const d of tabDefs) {
      const b = btns[d.id];
      const on = d.id === id;
      b.setAttribute('aria-selected', on ? 'true' : 'false');
      b.tabIndex = on ? 0 : -1;
      if (on && focus) b.focus();
    }
    panel.setAttribute('aria-labelledby', `${base}-${id}`);
    panel.replaceChildren(tabDefs.find((d) => d.id === id).render());
    panel.scrollTop = 0;
  }

  tabDefs.forEach((d, i) => {
    const b = h('button', {
      type: 'button', role: 'tab', id: `${base}-${d.id}`, class: 'pk-tab', 'aria-controls': `${base}-panel`,
      onclick: () => select(d.id),
      onkeydown: (e) => {
        const dir = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
        if (e.key === 'Home' || e.key === 'End') {
          e.preventDefault();
          select(tabDefs[e.key === 'Home' ? 0 : tabDefs.length - 1].id, true);
        } else if (dir) {
          e.preventDefault();
          select(tabDefs[(i + dir + tabDefs.length) % tabDefs.length].id, true);
        }
      },
    }, icon(d.icon, { size: 18 }), h('span', {}, d.label));
    btns[d.id] = b;
    tablist.append(b);
  });

  const navBtn = (dir) => {
    const fn = dir === 'up' ? o.onPrev : o.onNext;
    return h('button', {
      type: 'button', class: 'pk-iconbtn',
      'aria-label': dir === 'up' ? o.prevLabel : o.nextLabel,
      disabled: !fn, onclick: () => fn?.(),
    }, icon(dir === 'up' ? 'chevronUp' : 'chevronDown', { size: 20 }));
  };

  const el = h('article', { class: `pk-card pk-mail ${o.className || ''}`, 'aria-label': o.label },
    o.exampleNote ? h('p', { class: 'example-tag pk-mail__example' }, o.exampleNote) : null,
    h('div', { class: 'pk-mail__bar' },
      tablist,
      o.emptyText ? h('span', { class: 'pk-mail__none' }, o.emptyText) : null,
      h('span', { class: 'pk-mail__pos' },
        o.position ? h('span', { class: 'tabular' }, o.position) : null,
        navBtn('up'), navBtn('down'))),
    panel);
  select(tabDefs[0].id);
  return { el, select };
}

/** White document page on a grey background (attachment, enclosure, offer). */
export function docPage(name, body, extra = '') {
  return h('div', { class: 'pk-doc' },
    h('p', { class: 'pk-doc__head' }, h('span', { class: 'pk-doc__name' }, name), extra ? h('span', {}, extra) : null),
    h('div', { class: 'pk-doc__page' }, body));
}

/** Form-like document content: label/value pairs. */
export function formFields(fields) {
  return h('dl', { class: 'pk-doc__form' }, fields.flatMap((f) => [h('dt', {}, f.label), h('dd', {}, f.value)]));
}

// --------------------------------------------------------------- mail card

/**
 * A message in a mail-client look with the tab "Nachricht" (or messageLabel) and one tab per attachment.
 * @param {{message:{from:string, subject:string, received:string, weekday?:string, body:string, attachments?:object[]},
 *          index:number, total:number, onPrev?:any, onNext?:any, exampleNote?:string, messageLabel?:string,
 *          position?:string, prevLabel?:string, nextLabel?:string}} o
 *   attachments: {name, pages?, fields?:[{label,value}] | pdf?:string | text?:string}
 */
export function mailCard(o) {
  const m = o.message;
  const att = Array.isArray(m.attachments) ? m.attachments : [];
  const card = tabCard({
    label: m.subject,
    tabsLabel: t('pk.tabsLabel'),
    tabs: [{ id: 'msg', label: o.messageLabel || t('pk.tabMessage'), icon: 'mail', render: () => messagePanel(m, att, (i) => card.select(`att${i}`, true)) },
      ...att.map((a, i) => ({ id: `att${i}`, label: a.tab || a.name, icon: 'clip', render: () => attachmentPanel(a) }))],
    emptyText: att.length === 0 ? t('pk.noAttachments') : null,
    position: o.position || t('pk.position', { n: o.index + 1, total: o.total }),
    prevLabel: o.prevLabel || t('pk.prevEntry'),
    nextLabel: o.nextLabel || t('pk.nextEntry'),
    onPrev: o.onPrev,
    onNext: o.onNext,
    exampleNote: o.exampleNote,
  });
  return card.el;
}

function messagePanel(m, att, openAttachment) {
  const when = m.weekday ? `${m.weekday} ${m.received}` : m.received;
  return h('div', { class: 'pk-msg' },
    h('h3', { class: 'pk-msg__subject' }, m.subject),
    h('div', { class: 'pk-msg__head' },
      avatar(m.from),
      h('div', { class: 'pk-msg__who' },
        h('div', { class: 'pk-msg__line' },
          h('span', { class: 'pk-msg__from' }, m.from),
          h('span', { class: 'pk-msg__when tabular' }, when)),
        h('div', { class: 'pk-msg__to' }, t('pk.toLine')))),
    att.length ? h('div', { class: 'pk-msg__files' }, att.map((a, i) => h('button', {
      type: 'button', class: 'pk-file', onclick: () => openAttachment(i),
    }, icon('pdf', { size: 28 }), h('span', { class: 'pk-file__text' }, h('span', { class: 'pk-file__name' }, a.name), h('span', { class: 'pk-file__open' }, t('pk.openInTab')))))) : null,
    h('div', { class: 'pk-msg__body prose' }, md(m.body)));
}

function attachmentPanel(a) {
  const pages = Number.isInteger(a.pages) ? t('pk.pages', { n: a.pages }) : '';
  let page;
  if (Array.isArray(a.fields)) page = formFields(a.fields);
  else if (typeof a.pdf === 'string' && a.pdf.startsWith('/')) {
    page = h('object', { data: a.pdf, type: 'application/pdf', class: 'pk-doc__pdf', 'aria-label': a.name },
      h('a', { href: a.pdf, target: '_blank', rel: 'noopener' }, a.name));
  } else page = h('div', { class: 'prose doc' }, md(String(a.text || '')));
  return docPage(a.name, page, pages);
}

// ------------------------------------------------------------ warning field

/**
 * Red warning field above the card (time and system warnings only). role=alert announces it once when it
 * appears; afterwards only inner nodes with aria-live=off change, so the time updates silently. No animation.
 * @param {{openKey?:string, doneKey?:string}} keys texts for "X of N still open" / "all done"
 */
export function warningField({ openKey = 'pk.warnOpen', doneKey = 'pk.warnAllDone' } = {}) {
  const time = h('strong', { 'aria-live': 'off' });
  const rest = h('span', { 'aria-live': 'off' });
  const el = h('div', { class: 'pk-alert', role: 'alert', hidden: true },
    icon('warning', { size: 24, className: 'pk-alert__icon' }),
    h('p', {}, time, ' ', rest));
  let shown = false;
  return {
    el,
    /** @param {number|null} leftMs remaining time @param {number} warnMs threshold @param {number} open @param {number} total */
    update(leftMs, warnMs, open, total) {
      if (leftMs === null || leftMs > warnMs) {
        if (shown) {
          el.hidden = true;
          shown = false;
        }
        return;
      }
      const s = Math.max(0, Math.ceil(leftMs / 1000));
      const tt = t('pk.warnTime', { time: `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` });
      const rr = open > 0 ? t(openKey, { n: open, total }) : t(doneKey, { total });
      if (time.textContent !== tt) time.textContent = tt;
      if (rest.textContent !== rr) rest.textContent = rr;
      if (!shown) {
        el.hidden = false;
        shown = true;
      }
    },
  };
}

// ------------------------------------------------------------- answer card

/**
 * Choice as toggle buttons (aria-pressed) in a fixed grid of four columns, icon above the label.
 * Single choice: at most one option is pressed; a second click on it changes nothing.
 * Multiple choice (multi): every option toggles; the value is the list of pressed values in option order.
 * @param {{no?:number|null, legend:string, options:{value:string,label:string}[], field:string, value:any, disabled?:boolean,
 *          onChange:(v:any)=>void, multi?:boolean, icons?:Record<string,string>|((opt:object)=>string|null)|null, hint?:string}} o
 */
export function pressGroup({
  no, legend, options: opts, field, value, disabled, onChange, multi = false, icons = OPTION_ICONS[field] || null, hint,
}) {
  const buttons = [];
  const grid = h('div', { class: 'pk-options' });
  const hintId = hint ? uid('hint') : null;
  const fs = h('fieldset', { class: 'pk-group', dataset: { field }, 'aria-describedby': hintId },
    h('legend', { class: 'pk-group__legend' }, no ? h('span', { class: 'pk-group__no', 'aria-hidden': 'true' }, String(no)) : null, h('span', {}, legend)),
    hint ? h('p', { class: 'pk-group__hint', id: hintId }, hint) : null,
    grid);
  let current = multi ? new Set(Array.isArray(value) ? value : []) : value;
  const isOn = (v) => (multi ? current.has(v) : v === current);
  const sync = () => {
    for (const b of buttons) b.setAttribute('aria-pressed', isOn(b.dataset.value) ? 'true' : 'false');
  };
  const iconOf = (opt) => (typeof icons === 'function' ? icons(opt) : icons?.[opt.value] || null);
  for (const opt of opts) {
    const iconName = iconOf(opt);
    const b = h('button', {
      type: 'button', class: 'pk-option', 'aria-pressed': 'false', disabled, dataset: { value: opt.value },
      onclick: () => {
        if (b.disabled) return;
        if (multi) {
          if (current.has(opt.value)) current.delete(opt.value);
          else current.add(opt.value);
          sync();
          onChange(opts.map((x) => x.value).filter((v) => current.has(v)));
          return;
        }
        if (current === opt.value) return;
        current = opt.value;
        sync();
        onChange(opt.value);
      },
    },
    iconName ? icon(iconName, { size: 28, className: 'pk-option__icon' }) : null,
    h('span', { class: 'pk-option__label' }, opt.label),
    h('span', { class: 'pk-option__check', 'aria-hidden': 'true' }, icon('check', { size: 14, strokeWidth: 3 })));
    buttons.push(b);
    grid.append(b);
  }
  sync();
  return fs;
}

/**
 * Answer card below the tab card: title with "n von m Angaben offen" / "Vollständig", numbered groups,
 * footer with the save line and "Nächster …".
 * @param {{item:string, groups:object[], answers:object, disabled:boolean, onChange:(field:string, v:any)=>void,
 *          title?:string, note?:Node, footerLeft?:Node, onNext?:(()=>void)|null, nextLabel?:string, showNext?:boolean}} o
 *   groups: [{field, legend, options, multi?, icons?, hint?}] (see pressGroup)
 * @returns {{el: HTMLElement, refresh: () => void}} refresh() updates the status text after an answer
 */
export function answerCard(o) {
  const statusEl = h('span', { class: 'pk-answers__status' });
  const fields = o.groups.map((s) => s.field);
  const groups = o.note ? [o.note] : o.groups.map((s, i) => pressGroup({
    no: o.groups.length > 1 ? i + 1 : null,
    legend: s.legend,
    field: s.field,
    options: s.options,
    value: o.answers[o.item]?.[s.field] ?? null,
    disabled: o.disabled,
    multi: !!s.multi,
    icons: s.icons !== undefined ? s.icons : OPTION_ICONS[s.field] || null,
    hint: s.hint,
    onChange: (v) => o.onChange(s.field, v),
  }));
  const next = o.showNext === false ? null : h('button', {
    type: 'button', class: 'btn btn--primary pk-next', disabled: !o.onNext, onclick: () => o.onNext?.(),
  }, o.nextLabel || t('pk.next'));
  const titleId = uid('ans');
  const card = h('section', { class: 'pk-card pk-answers', 'aria-labelledby': titleId },
    h('header', { class: 'pk-answers__head' }, h('h2', { class: 'pk-card__title', id: titleId }, o.title || t('answersFor')), statusEl),
    ...groups,
    h('footer', { class: 'pk-answers__foot' }, o.footerLeft || h('span'), next));
  function refresh() {
    if (o.note) {
      statusEl.textContent = '';
      return;
    }
    const open = fields.length - setCount(o.answers, o.item, fields);
    statusEl.textContent = open === 0 ? t('pk.complete') : fields.length === 1 ? t('pk.openAnswer') : t('pk.openFields', { n: open, total: fields.length });
    statusEl.classList.toggle('is-complete', open === 0);
    if (open === 0) statusEl.prepend(icon('check', { size: 16, strokeWidth: 2.4 }));
  }
  refresh();
  return { el: card, refresh };
}

/**
 * Save state line with role=status: "Gespeichert 08:01:38" (time of the server confirmation),
 * "Nicht gespeichert – wird erneut versucht", "Lokal gespeichert …" in offline mode.
 * The node is rewritten only when the text changes.
 */
export function saveLine() {
  const el = h('p', { class: 'pk-save', role: 'status' });
  let last = '';
  return {
    el,
    /** @param {{kind:'saved'|'local'|'retry'|'none', text:string}} st */
    update(st) {
      const key = `${st.kind}|${st.text}`;
      if (key === last) return;
      last = key;
      el.dataset.kind = st.kind;
      const ok = st.kind === 'saved' || st.kind === 'local';
      el.replaceChildren(...(ok ? [icon('check', { size: 16, strokeWidth: 2.4 })] : []), h('span', {}, st.text));
    },
  };
}

// ---------------------------------------------------------- aids (column 3)

function disclosure({ title, extra, iconName, className, body }) {
  return h('details', { class: `pk-box ${className || ''}` },
    h('summary', { class: 'pk-box__summary' },
      icon(iconName, { size: 22, className: 'pk-box__icon' }),
      h('span', { class: 'pk-box__title' }, title, extra ? h('span', { class: 'pk-box__extra' }, ` ${extra}`) : null),
      icon('chevronDown', { size: 22, className: 'pk-box__chev' })),
    h('div', { class: 'pk-box__body' }, body));
}

/**
 * Splits a leading paragraph that is entirely bold ("**Teil 1: Postkorb (8 Minuten)**") from a text,
 * so that the box can show its own sub-headings without repeating it.
 * @returns {{headline: string|null, body: string}}
 */
export function splitHeadline(text) {
  const m = /^\*\*([^*\n]+)\*\*\s*(?:\n\n|$)/.exec(String(text));
  return m ? { headline: m[1].trim(), body: String(text).slice(m[0].length) } : { headline: null, body: String(text) };
}

/** Reference document of a part for the box "Bearbeitungshinweise" (sub-heading + text). */
function referenceDoc(content, part) {
  const sub = (title) => h('h3', { class: 'pk-box__sub' }, title);
  if (part === '2') {
    const g = content.teil2.guideline;
    return [sub(g.title),
      h('ol', { class: 'guideline__list' }, g.sections.map((s) => h('li', { class: 'guideline__sec' },
        h('h4', {}, `${t('sectionNr', { nr: s.nr })} ${s.title}`),
        h('div', {}, md(s.text)))))];
  }
  if (part === '3') {
    const { headline, body } = splitHeadline(content.teil3.brief);
    return [sub(headline || t('brief')), md(body)];
  }
  return [sub(t('gvp')), md(content.teil1.gvp)];
}

/**
 * Text of the task for the box: without its headline and without sentences that point to the box itself
 * ("Sie finden ihn rechts im gelben Kasten „Bearbeitungshinweise“."), which only make sense on the explanation page.
 */
export function taskForBox(intro) {
  return splitHeadline(intro).body.replace(/\s*[^.!?\n]*„Bearbeitungshinweise“[^.!?\n]*[.!?]/g, '');
}

/**
 * Column 3: instructions (task and reference document of the part), calculator, notepad; all collapsed on load.
 * Built once per part (not per entry), so the calculator keeps its state while the participant switches entries.
 * The calculator has a % key only in part 3 (discounts).
 * The notepad is shared by all parts; ctx.getNotes/ctx.setNotes keep it on this PC only (never transmitted, not scored).
 * @param {{content:object, getNotes?:()=>string, setNotes?:(text:string)=>void}} ctx
 */
export function aidsColumn(ctx, part = '1') {
  const { content } = ctx;
  const noteId = uid('note');
  const area = h('textarea', {
    id: noteId, class: 'pk-note', rows: '8',
    oninput: (e) => ctx.setNotes?.(e.target.value),
  });
  area.value = ctx.getNotes?.() || '';
  return h('div', { class: 'pk-aids' },
    disclosure({
      title: t('pk.instructions'),
      iconName: 'info',
      className: 'pk-box--hint',
      body: h('div', { class: 'prose' },
        h('h3', { class: 'pk-box__sub pk-box__sub--first' }, t('pk.task')),
        md(taskForBox(content[`teil${part}`].intro)),
        ...referenceDoc(content, part)),
    }),
    disclosure({ title: t('calcTitle'), iconName: 'calc', body: calculator({ percent: part === '3', title: false }) }),
    disclosure({
      title: t('pk.notes'),
      extra: t('pk.notesExtra'),
      iconName: 'note',
      body: h('div', {}, h('label', { for: noteId, class: 'visually-hidden' }, t('pk.notesLabel')), area),
    }));
}

// ---------------------------------------------------------- finish a part

/**
 * "Teil n abschließen" with an inline confirmation (no modal), placed below the list in column 1.
 * @param {{part:string, ready:()=>boolean, reason:string, question?:string, onFinish:()=>void, untimed?:boolean}} o
 *   ready: all tasks done (part 1 also after the late message); reason: shown while not ready;
 *   untimed: audit run without time limit (finishing is possible at any time, part 1 after the late message)
 * @returns {{el: HTMLElement, update: () => void}} update() re-evaluates ready()
 */
export function finishPanel(o) {
  const reason = o.untimed ? t('finish.reasonUntimed') : o.reason;
  const readyHint = o.untimed ? t('finish.readyUntimed') : t('finish.readyHint');
  const hintId = uid('finish');
  const btn = h('button', { type: 'button', class: 'btn pk-finish__btn', 'aria-describedby': hintId, onclick: () => open(true) }, t('finish.button', { part: o.part }));
  const hint = h('p', { class: 'pk-finish__hint', id: hintId });
  const confirmBtn = h('button', { type: 'button', class: 'btn btn--primary', onclick: () => o.onFinish() }, t('finish.confirm', { part: o.part }));
  const cancelBtn = h('button', { type: 'button', class: 'btn', onclick: () => { open(false); btn.focus(); } }, t('finish.cancel'));
  const confirm = h('div', { class: 'pk-finish__confirm', role: 'group', 'aria-label': t('finish.button', { part: o.part }), hidden: true },
    h('p', {}, o.question || t('finish.question', { part: o.part })),
    h('div', { class: 'pk-finish__actions' }, confirmBtn, cancelBtn));
  const el = h('section', { class: 'pk-card pk-finish' }, btn, hint, confirm);
  function open(on) {
    confirm.hidden = !on;
    btn.hidden = on;
    if (on) confirmBtn.focus();
  }
  function update() {
    const ready = o.ready();
    btn.disabled = !ready;
    const text = ready ? readyHint : reason;
    if (hint.textContent !== text) hint.textContent = text;
    if (!ready && !confirm.hidden) open(false);
  }
  update();
  return { el, update };
}

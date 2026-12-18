// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Small component layer: functions that render DOM.

import { h, uid } from './dom.js';

/**
 * Group of choice cards with native radio/checkbox semantics.
 * @param {{legend:string, name:string, options:{value:string,label:string}[], value:any, multi?:boolean,
 *          disabled?:boolean, layout?:'cards'|'segments', columns?:number, hint?:string, onChange:(v:any)=>void}} o
 */
export function choiceGroup(o) {
  const type = o.multi ? 'checkbox' : 'radio';
  const selected = new Set(o.multi ? (Array.isArray(o.value) ? o.value : []) : o.value ? [o.value] : []);
  const hintId = o.hint ? uid('hint') : null;
  const fs = h('fieldset', {
    class: `choices choices--${o.layout || 'cards'}`,
    'aria-describedby': hintId,
    dataset: { field: o.name },
  });
  if (o.columns) fs.style.setProperty('--cols', String(o.columns));
  fs.append(h('legend', {}, o.legend));
  if (o.hint) fs.append(h('p', { class: 'choices__hint', id: hintId }, o.hint));
  const list = h('div', { class: 'choices__list' });
  const name = uid(o.name);
  for (const opt of o.options) {
    const id = uid('opt');
    const input = h('input', {
      type,
      id,
      name,
      value: opt.value,
      checked: selected.has(opt.value),
      disabled: o.disabled,
      onchange: () => {
        if (o.multi) {
          const vals = [...list.querySelectorAll('input:checked')].map((i) => i.value);
          o.onChange(vals);
        } else if (input.checked) {
          o.onChange(opt.value);
        }
      },
    });
    list.append(h('label', { class: 'choice', for: id }, input, h('span', { class: 'choice__mark', 'aria-hidden': 'true' }), h('span', { class: 'choice__label' }, opt.label)));
  }
  fs.append(list);
  return fs;
}

/** Banner (no modal). */
export function banner(text, kind = 'info') {
  return h('div', { class: `banner banner--${kind}` }, text);
}

export function formatClock(ms) {
  const s = Math.max(0, Math.ceil(ms / 1000));
  const m = Math.floor(s / 60);
  return `${String(m).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
}

export function formatTime(ts) {
  return new Intl.DateTimeFormat('de-DE', { hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: 'Europe/Berlin' }).format(new Date(ts));
}

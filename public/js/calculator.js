// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Calculator with integer cent arithmetic (two decimals), decimal comma, one line of history.
// Inputs are neither stored nor transmitted.

import { h } from './dom.js';
import { t, de } from './i18n/de.js';

const SCALE = 100n;
/** Maximum number of digits of an entry. */
export const MAX_DIGITS = 14;

/** Parse "1234,5" to cents (BigInt). */
export function parseCents(s) {
  const neg = s.startsWith('-');
  const [intPart, frac = ''] = s.replace('-', '').split(',');
  const f = (frac + '00').slice(0, 2);
  const v = BigInt(intPart || '0') * SCALE + BigInt(f);
  return neg ? -v : v;
}

/** Format cents as "1.234,56". */
export function formatCents(c) {
  const neg = c < 0n;
  const a = neg ? -c : c;
  const intPart = (a / SCALE).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  const frac = (a % SCALE).toString().padStart(2, '0');
  return `${neg ? '-' : ''}${intPart},${frac}`;
}

function roundDiv(n, d) {
  // round half away from zero
  const neg = (n < 0n) !== (d < 0n);
  const an = n < 0n ? -n : n;
  const ad = d < 0n ? -d : d;
  const q = (an * 2n + ad) / (ad * 2n);
  return neg ? -q : q;
}

export function applyOp(a, op, b) {
  switch (op) {
    case '+': return a + b;
    case '-': return a - b;
    case '*': return roundDiv(a * b, SCALE);
    case '/':
      if (b === 0n) throw new Error('div0');
      return roundDiv(a * SCALE, b);
    default: return b;
  }
}

const OP_SYMBOL = { '+': '+', '-': '−', '*': '×', '/': '÷' };

/** Pure calculator state machine (exported for tests). */
export function createCalc() {
  const s = { entry: '0', acc: null, op: null, history: '', fresh: true, error: false };
  const cur = () => parseCents(s.entry);
  const api = {
    state: s,
    display() {
      return s.error ? t('calcError') : formatEntry(s.entry);
    },
    digit(d) {
      if (s.error) api.clear();
      if (s.fresh) {
        s.entry = d;
        s.fresh = false;
        return;
      }
      const [, frac] = s.entry.split(',');
      if (frac !== undefined && frac.length >= 2) return;
      if (s.entry.replace(/[-,]/g, '').length >= MAX_DIGITS) return;
      s.entry = s.entry === '0' ? d : s.entry === '-0' ? `-${d}` : s.entry + d;
    },
    comma() {
      if (s.error) api.clear();
      if (s.fresh) {
        s.entry = '0,';
        s.fresh = false;
        return;
      }
      if (!s.entry.includes(',')) s.entry += ',';
    },
    back() {
      if (s.error || s.fresh) return;
      s.entry = s.entry.length > 1 ? s.entry.slice(0, -1) : '0';
      if (s.entry === '-' || s.entry === '') s.entry = '0';
    },
    clear() {
      Object.assign(s, { entry: '0', acc: null, op: null, history: '', fresh: true, error: false });
    },
    op(o) {
      if (s.error) return;
      try {
        if (s.op && !s.fresh) {
          s.acc = applyOp(s.acc, s.op, cur());
        } else if (s.acc === null || !s.op) {
          s.acc = cur();
        }
        s.op = o;
        s.entry = formatCents(s.acc).replace(/\./g, '');
        s.history = `${formatCents(s.acc)} ${OP_SYMBOL[o]}`;
        s.fresh = true;
      } catch {
        s.error = true;
      }
    },
    percent() {
      if (s.error) return;
      const b = cur();
      // a + b % => b % of a; standalone => b / 100
      const v = s.op && s.acc !== null ? roundDiv(s.acc * b, 100n * SCALE) : roundDiv(b, 100n);
      s.entry = formatCents(v).replace(/\./g, '');
      s.fresh = false;
    },
    equals() {
      if (s.error || !s.op) return;
      try {
        const b = cur();
        const r = applyOp(s.acc, s.op, b);
        s.history = `${formatCents(s.acc)} ${OP_SYMBOL[s.op]} ${formatCents(b)} =`;
        s.entry = formatCents(r).replace(/\./g, '');
        s.acc = null;
        s.op = null;
        s.fresh = true;
      } catch {
        s.error = true;
        s.history = '';
      }
    },
  };
  return api;
}

function formatEntry(entry) {
  const neg = entry.startsWith('-');
  const [i, f] = entry.replace('-', '').split(',');
  const grouped = i.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  return `${neg ? '-' : ''}${grouped}${f !== undefined ? ',' + f : ''}`;
}

/**
 * Calculator widget.
 * @param {{onUse?: () => void, percent?: boolean, title?: boolean}} o percent: show the % key (part 3);
 *   title: own heading (false when the calculator sits in a titled box).
 */
export function calculator({ onUse, percent = true, title = true } = {}) {
  const calc = createCalc();
  const history = h('div', { class: 'calc__history' });
  const display = h('output', { class: 'calc__display', 'aria-live': 'polite', 'aria-label': t('calcDisplay') });
  function render() {
    display.textContent = calc.display();
    history.textContent = calc.state.history || ' ';
  }
  function press(fn) {
    fn();
    render();
    if (onUse) onUse();
  }
  const K = de.calcKeys;
  const digit = (d) => [d, d, () => calc.digit(d)];
  const ops = {
    div: ['÷', K.divide, () => calc.op('/'), 'calc__key--op'],
    mul: ['×', K.multiply, () => calc.op('*'), 'calc__key--op'],
    minus: ['−', K.minus, () => calc.op('-'), 'calc__key--op'],
    plus: ['+', K.plus, () => calc.op('+'), 'calc__key--op'],
    eq: ['=', K.equals, () => calc.equals(), 'calc__key--eq'],
    comma: [',', K.comma, () => calc.comma()],
  };
  const keys = percent
    ? [
      ['C', K.clear, () => calc.clear(), 'calc__key--fn'], ['⌫', K.back, () => calc.back(), 'calc__key--fn'], ['%', K.percent, () => calc.percent(), 'calc__key--fn'], ops.div,
      digit('7'), digit('8'), digit('9'), ops.mul,
      digit('4'), digit('5'), digit('6'), ops.minus,
      digit('1'), digit('2'), digit('3'), ops.plus,
      ['0', '0', () => calc.digit('0'), 'calc__key--wide'], ops.comma, ops.eq,
    ]
    : [
      ['C', K.clear, () => calc.clear(), 'calc__key--fn calc__key--wide'], ['⌫', K.back, () => calc.back(), 'calc__key--fn calc__key--wide'],
      digit('7'), digit('8'), digit('9'), ops.div,
      digit('4'), digit('5'), digit('6'), ops.mul,
      digit('1'), digit('2'), digit('3'), ops.minus,
      digit('0'), ops.comma, ops.eq, ops.plus,
    ];
  const grid = h('div', { class: 'calc__keys' }, keys.map(([label, aria, fn, cls]) => h('button', {
    type: 'button', class: `calc__key ${cls || ''}`, 'aria-label': aria, onclick: () => press(fn),
  }, label)));
  const root = h('section', {
    class: `calc${percent ? '' : ' calc--simple'}`, 'aria-label': t('calcTitle'), tabindex: '0',
    onkeydown: (e) => {
      const map = {
        Enter: () => calc.equals(), '=': () => calc.equals(), Backspace: () => calc.back(), Escape: () => calc.clear(), Delete: () => calc.clear(),
        '+': () => calc.op('+'), '-': () => calc.op('-'), '*': () => calc.op('*'), x: () => calc.op('*'), '/': () => calc.op('/'),
        ',': () => calc.comma(), '.': () => calc.comma(),
      };
      if (percent) map['%'] = () => calc.percent();
      let fn = map[e.key];
      if (!fn && /^[0-9]$/.test(e.key)) fn = () => calc.digit(e.key);
      if (fn) {
        // Enter on a focused key button activates the button itself
        if (e.key === 'Enter' && e.target instanceof HTMLButtonElement) return;
        e.preventDefault();
        press(fn);
      }
    },
  }, title ? h('h3', { class: 'calc__title' }, t('calcTitle')) : null, h('div', { class: 'calc__screen' }, history, display), grid);
  render();
  return root;
}

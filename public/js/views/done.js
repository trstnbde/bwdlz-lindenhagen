// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Final page. No points, no correct answers. "Neu starten" prepares the PC for the next candidate.

import { h } from '../dom.js';
import { t } from '../i18n/de.js';

/**
 * @param {HTMLElement} root
 * @param {{onRestart: () => void, offline?: boolean}} o
 */
export function renderDone(root, o = {}) {
  const status = h('p', { class: 'muted', role: 'status' }, t('doneSaving'));
  const restart = h('button', {
    type: 'button', class: 'btn btn--primary btn--large', hidden: true,
    onclick: () => {
      restart.disabled = true;
      o.onRestart?.();
    },
  }, t('restart'));
  // hand-evaluation code: for the supervisor, also printed in the answer PDF
  const codeValue = h('p', { class: 'done__code-value', id: 'hand-code' });
  const codeBox = h('section', { class: 'done__code', hidden: true, 'aria-labelledby': 'hand-code-label' },
    h('h2', { id: 'hand-code-label' }, t('doneCodeLabel')),
    codeValue,
    h('p', { class: 'muted' }, t('doneCodeHint')));
  root.append(h('div', { class: 'center-page' },
    h('section', { class: 'done card' },
      h('h1', {}, t('doneTitle')),
      h('p', { class: 'done__text' }, t('doneText')),
      o.offline ? h('p', { class: 'note' }, t('doneOffline')) : null,
      codeBox,
      status,
      h('p', { class: 'muted done__restart-hint' }, t('restartHint')),
      restart)));
  return {
    tick() {},
    onAnswer() {},
    relock() {},
    /** @param {string} code grouped hand-evaluation code */
    setHandCode(code) {
      codeValue.textContent = code;
      codeBox.hidden = !code;
    },
    setSaved() {
      status.textContent = t('doneSaved');
      restart.hidden = false;
    },
  };
}

export function renderError(root, message) {
  root.append(h('div', { class: 'center-page' }, h('section', { class: 'card', role: 'alert' }, h('h1', {}, t('errorTitle')), h('p', {}, message))));
}

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Start page: three digit fields for the ID.

import { h } from '../dom.js';
import { t } from '../i18n/de.js';
import { isValidId } from '../idcheck.js';

/**
 * @param {HTMLElement} root
 * @param {{onSubmit:(id:string)=>Promise<{ok:boolean, message?:string, info?:string}>, onContinue:()=>void, notice?:string}} o
 */
export function renderLogin(root, o) {
  const inputs = [0, 1, 2].map((i) => h('input', {
    class: 'digit', inputmode: 'numeric', autocomplete: 'off', maxlength: '1', pattern: '[0-9]',
    'aria-label': t('loginDigit', { n: i + 1 }), id: `digit-${i}`,
  }));
  const msg = h('p', { class: 'login__msg', role: 'alert', id: 'login-msg' });
  const info = h('p', { class: 'login__info', role: 'status' });
  const submit = h('button', { type: 'submit', class: 'btn btn--primary btn--large' }, t('loginSubmit'));
  const cont = h('button', { type: 'button', class: 'btn btn--primary btn--large', hidden: true, onclick: () => o.onContinue() }, t('loginContinue'));
  const value = () => inputs.map((i) => i.value).join('');

  inputs.forEach((inp, i) => {
    inp.setAttribute('aria-describedby', 'login-msg');
    inp.addEventListener('input', () => {
      inp.value = inp.value.replace(/[^0-9]/g, '').slice(-1);
      msg.textContent = '';
      inputs.forEach((x) => x.removeAttribute('aria-invalid'));
      if (inp.value && i < 2) inputs[i + 1].focus();
      if (value().length === 3) {
        if (!isValidId(value()) && value() !== o.offlineId) {
          msg.textContent = t('loginCheckId');
          inputs.forEach((x) => x.setAttribute('aria-invalid', 'true'));
        }
      }
    });
    inp.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace' && !inp.value && i > 0) inputs[i - 1].focus();
      if (e.key === 'ArrowLeft' && i > 0) inputs[i - 1].focus();
      if (e.key === 'ArrowRight' && i < 2) inputs[i + 1].focus();
    });
    inp.addEventListener('paste', (e) => {
      const txt = (e.clipboardData?.getData('text') || '').replace(/\D/g, '').slice(0, 3);
      if (txt.length) {
        e.preventDefault();
        [...txt].forEach((d, k) => { inputs[k].value = d; });
        inputs[Math.min(txt.length, 2)].focus();
      }
    });
  });

  const form = h('form', {
    class: 'login card', novalidate: true,
    onsubmit: async (e) => {
      e.preventDefault();
      const id = value();
      if (o.offlineId && id === o.offlineId) {
        o.onOffline();
        return;
      }
      if (!isValidId(id)) {
        msg.textContent = t('loginCheckId');
        inputs.forEach((x) => x.setAttribute('aria-invalid', 'true'));
        inputs[0].focus();
        return;
      }
      submit.disabled = true;
      info.textContent = t('loginBusy');
      const r = await o.onSubmit(id);
      submit.disabled = false;
      if (r.ok) {
        info.textContent = r.info || '';
        inputs.forEach((x) => { x.disabled = true; });
        submit.hidden = true;
        cont.hidden = false;
        cont.focus();
      } else {
        info.textContent = '';
        msg.textContent = r.message || t('loginCheckId');
      }
    },
  },
  h('h1', {}, t('loginTitle')),
  h('p', {}, t('loginIntro')),
  o.notice ? h('p', { class: 'banner banner--warn' }, o.notice) : null,
  h('div', { class: 'digits' }, inputs),
  msg, info, submit, cont);
  root.append(h('div', { class: 'center-page' }, form));
  inputs[0].focus();
}

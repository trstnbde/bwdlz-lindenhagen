// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Offline emergency mode (ID 999): the supervisor sets up a run without backend.

import { h, uid } from '../dom.js';
import { t } from '../i18n/de.js';
import { isValidId } from '../idcheck.js';
import { choiceGroup } from '../ui.js';

/**
 * @param {HTMLElement} root
 * @param {{onStart: (o: {code: string, runId: string|number, variant: string, extPct: number}) => Promise<{ok: boolean, message?: string}>, onCancel: () => void}} o
 */
export function renderOfflineSetup(root, o) {
  const state = { variant: null, run: null };
  const idInput = h('input', { id: uid('cand'), class: 'input', inputmode: 'numeric', maxlength: '3', autocomplete: 'off', pattern: '[0-9]{3}' });
  const extInput = h('input', { id: uid('ext'), class: 'input input--narrow', type: 'number', min: '0', max: '200', step: '5', value: '0' });
  const msg = h('p', { class: 'login__msg', role: 'alert' });
  // the audit run has no time limit: no extension, hint instead
  const auditHint = h('p', { class: 'note offline-setup__audit', hidden: true }, t('offlineAuditHint'));
  function onRun(v) {
    state.run = v;
    msg.textContent = '';
    const audit = v === 'audit';
    extInput.disabled = audit;
    auditHint.hidden = !audit;
  }
  const runList = o.runs || [1, 2, 3, 4, 5].map((id) => ({ id }));
  const runs = runList.map((r) => ({ value: String(r.id), label: r.date ? t('offlineRunDated', { n: r.id, date: r.date, time: r.time }) : t('offlineRun', { n: r.id }) }));
  runs.push({ value: 'audit', label: t('offlineRunAudit') });
  const form = h('form', {
    class: 'login card offline-setup', novalidate: true,
    onsubmit: async (e) => {
      e.preventDefault();
      msg.textContent = '';
      const raw = idInput.value.trim();
      if (raw !== '' && !isValidId(raw)) {
        msg.textContent = t('loginCheckId');
        idInput.focus();
        return;
      }
      if (!state.run) {
        msg.textContent = t('offlineRunMissing');
        return;
      }
      if (!state.variant) {
        msg.textContent = t('offlineVariantMissing');
        return;
      }
      const ext = state.run === 'audit' ? 0 : Math.max(0, Math.min(200, Number(extInput.value) || 0));
      const code = raw === '' ? '999' : raw;
      const r = await o.onStart({ code, runId: state.run === 'audit' ? 'audit' : Number(state.run), variant: state.variant, extPct: ext });
      if (!r.ok) msg.textContent = r.message || t('errorGeneric');
    },
  },
  h('p', { class: 'eyebrow' }, t('offlineMode')),
  h('h1', {}, t('offlineTitle')),
  h('p', {}, t('offlineIntro')),
  h('label', { for: idInput.id }, t('offlineCandidate')),
  idInput,
  h('p', { class: 'muted' }, t('offlineCandidateHint')),
  choiceGroup({ legend: t('offlineRunLabel'), name: 'offline-run', options: runs, value: null, layout: 'segments', columns: 3, onChange: onRun }),
  auditHint,
  choiceGroup({
    legend: t('offlineVariant'), name: 'offline-variant', layout: 'segments', columns: 3, value: null,
    options: ['A', 'B', 'C'].map((v) => ({ value: v, label: t('offlineVariantOption', { v }) })),
    onChange: (v) => { state.variant = v; msg.textContent = ''; },
  }),
  h('label', { for: extInput.id }, t('offlineExt')),
  h('div', {}, extInput, ' %'),
  msg,
  h('button', { type: 'submit', class: 'btn btn--primary btn--large' }, t('offlineStart')),
  h('button', { type: 'button', class: 'btn', onclick: () => o.onCancel() }, t('offlineCancel')));
  root.append(h('div', { class: 'center-page' }, form));
  idInput.focus();
}

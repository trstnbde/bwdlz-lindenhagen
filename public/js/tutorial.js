// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Guided tutorial on the explanation pages (coach marks). Best practices it follows: learning by
// doing on the real controls, short tours (at most 7 steps), progress "Schritt n von N", skippable
// and repeatable, never blocking the page (non-modal), keyboard operable, focus on the step title
// and an announcement per step through the page announcer.

import { h, uid } from './dom.js';
import { t } from './i18n/de.js';
import { icon } from './icons.js';

/** Width below which the step card is shown as a sheet at the bottom of the screen. */
const SHEET_BELOW = 1000;
const GAP = 16;

/**
 * @typedef {{target: () => (Element|null), title: string, text: string,
 *            task?: {label: string, done: () => boolean}, enter?: () => void, leave?: () => void}} Step
 * @param {{steps: Step[], state: {step: number, done: boolean}, save: () => void,
 *          announce: (text: string) => void, onFinish?: () => void}} o
 * @returns {{tick: () => void, restart: () => void, destroy: () => void, isActive: () => boolean}}
 */
export function createTutorial(o) {
  const st = o.state;
  const titleId = uid('tut');
  const textId = uid('tut');
  const progress = h('p', { class: 'tut__progress' });
  const dots = h('span', { class: 'tut__dots', 'aria-hidden': 'true' });
  const title = h('h2', { class: 'tut__title', id: titleId, tabindex: '-1' });
  const text = h('p', { class: 'tut__text', id: textId });
  const taskBox = h('p', { class: 'tut__task' });
  const back = h('button', { type: 'button', class: 'btn', onclick: () => go(st.step - 1) }, t('tut.back'));
  const next = h('button', { type: 'button', class: 'btn btn--primary', onclick: () => go(st.step + 1) });
  const skip = h('button', { type: 'button', class: 'btn btn--ghost tut__skip', onclick: () => finish(true) }, t('tut.skip'));
  const el = h('section', {
    class: 'tut', role: 'dialog', 'aria-modal': 'false', 'aria-labelledby': titleId, 'aria-describedby': textId, hidden: true,
    onkeydown: (e) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        finish(true);
      }
    },
  },
  h('div', { class: 'tut__head' }, progress, dots),
  title, text, taskBox,
  h('div', { class: 'tut__actions' }, back, next, skip));

  let current = null; // index of the rendered step
  let target = null;
  let advanceTimer = null;
  let taskWasDone = false;

  function clearTarget() {
    target?.classList.remove('tut-target');
    target = null;
  }

  function place() {
    if (el.hidden || !target) return;
    const sheet = window.innerWidth < SHEET_BELOW;
    el.classList.toggle('tut--sheet', sheet);
    if (sheet) {
      el.style.left = '';
      el.style.top = '';
      return;
    }
    const r = target.getBoundingClientRect();
    const w = el.offsetWidth;
    const hgt = el.offsetHeight;
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    let left;
    let top = Math.max(GAP, Math.min(r.top, vh - hgt - GAP));
    if (r.right + GAP + w <= vw - GAP) left = r.right + GAP;
    else if (r.left - GAP - w >= GAP) left = r.left - GAP - w;
    else {
      // no room beside the target: below or above it
      left = Math.max(GAP, Math.min(r.left, vw - w - GAP));
      top = r.bottom + GAP + hgt <= vh - GAP ? r.bottom + GAP : Math.max(GAP, r.top - GAP - hgt);
    }
    el.style.left = `${Math.round(left)}px`;
    el.style.top = `${Math.round(top)}px`;
  }

  function render(focus) {
    const step = o.steps[st.step];
    if (current !== null && current !== st.step) o.steps[current].leave?.();
    if (current !== st.step) step.enter?.();
    current = st.step;
    clearTarget();
    target = step.target();
    // the card sits right before its target in the DOM: Tab leads from the card into the target
    if (target) {
      target.classList.add('tut-target');
      target.before(el);
      target.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
    } else document.body.append(el);
    const n = st.step + 1;
    const total = o.steps.length;
    progress.textContent = t('tut.progress', { n, total });
    dots.replaceChildren(...o.steps.map((_, i) => h('span', { class: `tut__dot${i < st.step ? ' is-done' : ''}${i === st.step ? ' is-current' : ''}` })));
    title.textContent = step.title;
    text.textContent = step.text;
    back.disabled = st.step === 0;
    next.textContent = n === total ? t('tut.finish') : t('tut.next');
    taskWasDone = !!step.task?.done();
    renderTask(step);
    el.hidden = false;
    place();
    if (focus) title.focus({ preventScroll: true });
    o.announce(t('tut.announce', { n, total, title: step.title }));
  }

  function renderTask(step) {
    if (!step.task) {
      taskBox.hidden = true;
      return;
    }
    const done = step.task.done();
    taskBox.hidden = false;
    taskBox.classList.toggle('is-done', done);
    taskBox.replaceChildren(
      icon(done ? 'check' : 'play', { size: 18, className: 'tut__task-icon' }),
      h('span', {}, h('strong', {}, done ? t('tut.taskDone') : t('tut.task')), ' ', step.task.label));
  }

  function go(i) {
    clearTimeout(advanceTimer);
    if (i < 0) return;
    if (i >= o.steps.length) {
      finish(false);
      return;
    }
    st.step = i;
    st.done = false;
    o.save();
    render(true);
  }

  function finish(skipped) {
    clearTimeout(advanceTimer);
    if (current !== null) o.steps[current].leave?.();
    current = null;
    clearTarget();
    el.hidden = true;
    st.done = true;
    st.skipped = skipped;
    o.save();
    o.announce(skipped ? t('tut.skipped') : t('tut.done'));
    o.onFinish?.();
  }

  function onViewport() {
    place();
  }
  window.addEventListener('resize', onViewport);
  document.addEventListener('scroll', onViewport, true);

  if (!st.done) render(false);

  return {
    /** Called every 250 ms: task state, automatic advance and position. */
    tick() {
      if (st.done || current === null) return;
      const step = o.steps[st.step];
      if (step.task) {
        const done = step.task.done();
        if (done !== taskWasDone) {
          taskWasDone = done;
          renderTask(step);
          if (done) {
            o.announce(`${t('tut.taskDone')} ${step.task.label}`);
            advanceTimer = setTimeout(() => go(st.step + 1), 900);
          }
        }
      }
      place();
    },
    restart() {
      st.step = 0;
      st.done = false;
      o.save();
      render(true);
    },
    destroy() {
      clearTimeout(advanceTimer);
      if (current !== null) o.steps[current].leave?.();
      clearTarget();
      el.remove();
      window.removeEventListener('resize', onViewport);
      document.removeEventListener('scroll', onViewport, true);
    },
    isActive: () => !st.done,
  };
}

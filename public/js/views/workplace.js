// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Layout "Arbeitsplatz" (25 / 50 / 25) and the generic list part used by parts 2 and 3
// (part 1 has its own view because of the late message):
// list with progress and "Teil n abschließen" | warning field, card with tabs, answer card | instructions, calculator, notepad.

import { h, clear } from '../dom.js';
import { t } from '../i18n/de.js';
import {
  inboxCard, simpleEntryBody, warningField, answerCard, saveLine, aidsColumn, finishPanel, setCount,
} from './workplace-ui.js';

/**
 * Three-column layout (25 / 50 / 25). Each column scrolls on its own, so the page itself
 * does not scroll on a desktop screen; below 1000 px the columns are stacked (see app.css).
 */
export function pkLayout(className, col1, col2, col3, labels = {}) {
  return h('div', { class: `pk ${className}` },
    h('section', { class: 'pk__col pk__col--inbox', 'aria-label': labels.list || t('inbox') }, col1),
    h('section', { class: 'pk__col pk__col--main', 'aria-label': labels.main || t('pk.tabMessage') }, col2),
    h('aside', { class: 'pk__col pk__col--aids', 'aria-label': t('pk.instructions') }, col3));
}

/** Status of an item for the list: open, partial (n of total) or complete. */
export function itemStatus(answers, item, fields) {
  const n = setCount(answers, item, fields);
  return { status: n === 0 ? 'open' : n === fields.length ? 'complete' : 'partial', n, total: fields.length };
}

/**
 * Renders a part as list | card with tabs + answer card | aids, wired to the controller.
 * Only the selected item's card and answer card are rebuilt on selection; the list updates in place
 * and the aids column is built once.
 * @param {HTMLElement} root
 * @param {object} ctx controller context (see app.js: answers, setAnswer, locked, remaining, warnMs, saveState, canFinish, finishPart)
 * @param {{part:'2'|'3', items:string[], uiKey:string, listTitle:string, countKey:string, warnOpenKey:string, warnDoneKey:string,
 *          answerTitle:string, nextLabel:string, reasonKey:string, finishQuestion?:string, mainLabel:string,
 *          entryOf:(item:string, i:number)=>object, entryBody?:(e:object)=>Node[], fieldsOf:(item:string)=>string[],
 *          groupsOf:(item:string)=>object[], docCard:(item:string, nav:{index:number,total:number,onPrev:any,onNext:any})=>Node}} cfg
 */
export function renderListPart(root, ctx, cfg) {
  const { part, items } = cfg;
  let selected = items.includes(ctx.ui[cfg.uiKey]) ? ctx.ui[cfg.uiKey] : items[0];
  const statusOf = (item) => itemStatus(ctx.answers, item, cfg.fieldsOf(item));
  const doneCount = () => items.filter((i) => statusOf(i).status === 'complete').length;

  const list = inboxCard({
    title: cfg.listTitle,
    countKey: cfg.countKey,
    statusKeys: cfg.statusKeys,
    total: items.length,
    entries: items.map(cfg.entryOf),
    entryBody: cfg.entryBody || simpleEntryBody,
    statusOf,
    doneCount,
    onSelect: (item) => select(item),
  });
  const finish = finishPanel({
    part, ready: () => ctx.canFinish(part), reason: t(cfg.reasonKey), question: cfg.finishQuestion, onFinish: () => ctx.finishPart(part),
    untimed: !!ctx.session?.untimed,
  });
  const warn = warningField({ openKey: cfg.warnOpenKey, doneKey: cfg.warnDoneKey });
  const docHost = h('div', { class: 'pk-dochost' });
  const answersHost = h('div', { class: 'pk-answershost' });
  const save = saveLine();
  let card = null;

  function move(delta) {
    const i = items.indexOf(selected) + delta;
    return i >= 0 && i < items.length ? () => select(items[i], true) : null;
  }

  function renderDoc() {
    clear(docHost).append(cfg.docCard(selected, { index: items.indexOf(selected), total: items.length, onPrev: move(-1), onNext: move(1) }));
  }

  function renderAnswers() {
    card = answerCard({
      item: selected,
      groups: cfg.groupsOf(selected),
      answers: ctx.answers,
      disabled: ctx.locked(),
      onChange: (field, v) => ctx.setAnswer(selected, field, v),
      footerLeft: save.el,
      onNext: move(1),
      title: cfg.answerTitle,
      nextLabel: cfg.nextLabel,
    });
    clear(answersHost).append(card.el);
  }

  function select(item, focusDoc = false) {
    selected = item;
    ctx.ui[cfg.uiKey] = item;
    list.update(selected);
    renderDoc();
    renderAnswers();
    if (focusDoc) docHost.querySelector('[role="tab"][aria-selected="true"]')?.focus();
  }

  function tickWarn() {
    warn.update(ctx.remaining(), ctx.warnMs(), items.length - doneCount(), items.length);
    save.update(ctx.saveState());
  }

  root.append(pkLayout(`pk--part pk--p${part}`, [list.el, finish.el], [warn.el, docHost, answersHost], aidsColumn(ctx, part),
    { list: cfg.listTitle, main: cfg.mainLabel }));
  select(selected);
  tickWarn();

  return {
    onAnswer() {
      list.update(selected);
      card?.refresh();
      finish.update();
      tickWarn();
    },
    tick: tickWarn,
    relock() {
      renderAnswers();
      finish.update();
    },
    hasOwnWarning: true,
  };
}

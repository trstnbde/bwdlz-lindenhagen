// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Part 1: inbox (Postkorb) in the layout "Arbeitsplatz" (25 / 50 / 25):
// inbox with progress and "Teil 1 abschließen" | warning field, message, "Ihre Einordnung" | instructions, calculator, notepad.
// The inbox order is shuffled per participant; the late message appears at the end of the list after 50 % of the time.

import { h, clear } from '../dom.js';
import { t } from '../i18n/de.js';
import { P_ITEMS, P_FIELDS, LATE_ITEM, options } from '../schema.js';
import { shuffleFor } from '../shuffle.js';
import {
  inboxCard, mailCard, warningField, answerCard, saveLine, aidsColumn, finishPanel, setCount, lateNotice,
} from './workplace-ui.js';
import { pkLayout, itemStatus } from './workplace.js';

/** Fixed display order of the answer options of part 1 (canonical codes; labels come from the content). */
export const OPTION_ORDER = {
  klasse: ['sofort', 'heute', 'diese_woche', 'ablegen'],
  zustaendigkeit: ['sg1', 'sg2', 'sg3', 'keine'],
  schritt: ['unterlagen_anfordern', 'ablegen', 'selbst', 'termin_verschieben', 'weiterleiten'],
};

/** Options of a part-1 field in the fixed display order; unknown codes keep their place at the end. */
export function orderedOptions(content, item, field) {
  const order = OPTION_ORDER[field] || [];
  const rank = (v) => (order.includes(v) ? order.indexOf(v) : order.length);
  return [...options(content, item, field)].sort((a, b) => rank(a.value) - rank(b.value));
}

/** The three answer groups of an inbox item ("Klasse", "Zuständigkeit", "Nächster Schritt"). */
export function inboxGroups(content, item) {
  return P_FIELDS.map((field) => ({ field, legend: t(`pk.legend.${field}`), options: orderedOptions(content, item, field) }));
}

export function renderPostkorb(root, ctx) {
  const P = ctx.content.teil1;
  const order = shuffleFor(P_ITEMS, ctx.seed, 'teil1');
  const byId = Object.fromEntries(P.messages.map((m) => [m.id, m]));
  let lateVisible = ctx.lateArrived();
  let selected = ctx.ui.pSelected || order[0];
  if (selected === LATE_ITEM && !lateVisible) selected = order[0];

  const msg = (item) => (item === LATE_ITEM ? P.late : byId[item]);
  const entries = () => (lateVisible ? [...order, LATE_ITEM] : order);
  const doneCount = () => P_ITEMS.filter((i) => setCount(ctx.answers, i, P_FIELDS) === P_FIELDS.length).length;
  const entryOf = (item) => ({ ...msg(item), id: item, isNew: item === LATE_ITEM ? () => !ctx.ui.lateRead : () => false });

  const inbox = inboxCard({
    total: P_ITEMS.length,
    entries: entries().map(entryOf),
    doneCount,
    statusOf: (item) => (item === LATE_ITEM
      ? { status: ctx.ui.lateRead ? 'read' : 'unread', n: 0 }
      : itemStatus(ctx.answers, item, P_FIELDS)),
    onSelect: (item) => select(item),
  });
  const finish = finishPanel({
    part: '1',
    ready: () => ctx.canFinish('1'),
    reason: t('finish.reason1'),
    untimed: !!ctx.session?.untimed,
    onFinish: () => ctx.finishPart('1'),
  });
  const warn = warningField();
  const mailHost = h('div', { class: 'pk-mailhost' });
  const answersHost = h('div', { class: 'pk-answershost' });
  const save = saveLine();
  let card = null;

  function move(delta) {
    const list = entries();
    const i = list.indexOf(selected) + delta;
    return i >= 0 && i < list.length ? () => select(list[i], true) : null;
  }

  function renderMail() {
    const list = entries();
    clear(mailHost).append(mailCard({
      message: msg(selected),
      index: list.indexOf(selected),
      total: list.length,
      onPrev: move(-1),
      onNext: move(1),
    }));
  }

  function renderAnswers() {
    card = answerCard({
      item: selected,
      groups: inboxGroups(ctx.content, selected),
      answers: ctx.answers,
      disabled: ctx.locked(),
      onChange: (field, v) => ctx.setAnswer(selected, field, v),
      note: selected === LATE_ITEM ? h('p', { class: 'note' }, t('lateNoAnswer')) : null,
      footerLeft: save.el,
      onNext: move(1),
    });
    clear(answersHost).append(card.el);
  }

  // prominent notice for the late message; stays until the message is opened or the notice closed
  const notice = lateNotice({
    from: P.late.from,
    subject: P.late.subject,
    onOpen: () => select(LATE_ITEM, true),
    onClose: () => {
      ctx.ui.lateNoticeClosed = true;
      ctx.persistUi();
    },
  });
  ctx.mountNotice?.(notice.el);
  const showNotice = () => {
    if (lateVisible && !ctx.ui.lateRead && !ctx.ui.lateNoticeClosed && !ctx.locked()) notice.show();
  };

  function select(item, focusMail = false) {
    selected = item;
    ctx.ui.pSelected = item;
    if (item === LATE_ITEM && !ctx.ui.lateRead) {
      ctx.ui.lateRead = true;
      ctx.persistUi();
    }
    if (item === LATE_ITEM) notice.hide();
    inbox.update(selected);
    renderMail();
    renderAnswers();
    if (focusMail) mailHost.querySelector('[role="tab"][aria-selected="true"]')?.focus();
  }

  function tickWarn() {
    const open = P_ITEMS.length - doneCount();
    warn.update(ctx.remaining(), ctx.warnMs(), open, P_ITEMS.length);
    save.update(ctx.saveState());
  }

  root.append(pkLayout('pk--part pk--p1', [inbox.el, finish.el], [warn.el, mailHost, answersHost], aidsColumn(ctx, '1')));
  select(selected);
  tickWarn();
  showNotice();

  return {
    onAnswer() {
      inbox.update(selected);
      card?.refresh();
      finish.update();
      tickWarn();
    },
    tick() {
      if (!lateVisible && ctx.lateArrived()) {
        lateVisible = true;
        inbox.addEntry(entryOf(LATE_ITEM));
        inbox.update(selected);
        // "Eingang n von N" and the arrow buttons change; do not pull the focus away
        if (!mailHost.contains(document.activeElement)) renderMail();
        if (!answersHost.contains(document.activeElement)) renderAnswers();
        ctx.onLateMessage();
        showNotice();
        finish.update();
      }
      tickWarn();
    },
    relock() {
      renderAnswers();
      finish.update();
      if (ctx.locked()) notice.hide();
    },
    hasOwnWarning: true,
  };
}

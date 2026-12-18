// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Explanation page with a guided tutorial and an example task before each part (not scored, not
// transmitted). It uses the same layout "Arbeitsplatz" as the part that follows.

import { h } from '../dom.js';
import { t } from '../i18n/de.js';
import { md } from '../markdown.js';
import { formatClock } from '../ui.js';
import { P_FIELDS, F_FIELDS } from '../schema.js';
import { pkLayout, itemStatus } from './workplace.js';
import { inboxCard, simpleEntryBody, mailEntryBody, mailCard, answerCard, aidsColumn } from './workplace-ui.js';
import { createTutorial } from '../tutorial.js';
import { icon } from '../icons.js';
import { inboxGroups } from './postkorb.js';
import { caseMailCard, caseMessage, caseGroupSpecs } from './antrag.js';
import { offersCard, offerOptionIcon, sortOfferOptions } from './vergleich.js';

/**
 * Explanation and example of a part: column 1 explanation with the start button (disabled until the
 * supervisor starts the run; automatic start after at most 2 minutes) and the example entry,
 * column 2 the example card and a local answer card with the solution hint, column 3 the aids.
 * @param {HTMLElement} root
 * @param {object} ctx controller context
 * @param {'1'|'2'|'3'} part
 * @param {{state: () => {waiting: boolean, autoAt: number|null}, now: () => number, onStart: () => void}} o
 */
export function renderBrief(root, ctx, part, o) {
  const P = ctx.content[`teil${part}`];
  const local = {};
  // example answers stay local (not stored, not transmitted)
  const exampleCtx = { content: ctx.content, seed: ctx.seed, answers: local };

  const startBtn = h('button', { type: 'button', class: 'btn btn--primary btn--large', onclick: () => o.onStart() }, t('briefStart', { part }));
  const status = h('p', { class: 'brief__status', role: 'status' });
  const replayBtn = h('button', { type: 'button', class: 'btn btn--ghost brief__replay', onclick: () => tour.restart() },
    icon('replay', { size: 18 }), h('span', {}, t('tut.replay')));
  const startBox = h('div', { class: 'pk-briefcard__start' }, status, startBtn, replayBtn);
  const intro = h('section', { class: 'pk-card pk-briefcard' },
    h('p', { class: 'eyebrow' }, t('briefTitle')),
    part === '1' ? h('p', { class: 'muted' }, t('briefRunInfo', { run: ctx.session.run.id === 'audit' ? t('offlineRunAudit') : ctx.session.run.id, date: ctx.session.run.date, time: ctx.session.run.time })) : null,
    ctx.session.untimed ? h('p', { class: 'note brief__untimed' }, t('briefUntimed', { part })) : null,
    h('p', { class: 'brief__lead' }, t('tut.lead', { part })),
    // the full explanation stays available, collapsed
    h('details', { class: 'pk-briefcard__more' },
      h('summary', {}, t('tut.readIntro')),
      h('div', { class: 'prose' }, md(P.intro))),
    // stays visible at the bottom of the column while the explanation scrolls
    startBox);
  const hint = h('aside', { class: 'hint' }, h('h3', {}, t('briefHint')), h('div', { class: 'prose' }, md(P.example.hint)));

  // the example uses the options of a real item (2-3 has no amount), but its answers stay local
  let item;
  let fields;
  let entry;
  let entryBody = mailEntryBody;
  let doc;
  let cardOpts;
  const note = t('briefExampleNote');
  if (part === '1') {
    item = '1-01';
    fields = P_FIELDS;
    entry = { ...P.example.message, id: item };
    doc = mailCard({ message: P.example.message, index: 0, total: 1, exampleNote: note });
    cardOpts = { groups: inboxGroups(ctx.content, item) };
  } else if (part === '2') {
    item = '2-3';
    fields = F_FIELDS;
    entry = { id: item, ...caseMessage(P.example) };
    doc = caseMailCard(P.example, { exampleNote: note });
    cardOpts = { groups: caseGroupSpecs(exampleCtx, item, false), title: t('decision') };
  } else {
    item = 'example-3';
    fields = ['auswahl'];
    entry = { id: item, label: t('briefExample'), title: P.example.text };
    entryBody = simpleEntryBody;
    doc = offersCard(ctx.content.teil3.offers, { exampleNote: note });
    cardOpts = {
      groups: [{ field: 'auswahl', legend: P.example.text, options: sortOfferOptions(P.example.options), icons: offerOptionIcon }],
      title: t('v.answerTitle'),
    };
  }

  const flags = { selected: false };
  const statusOf = () => itemStatus(local, item, fields);
  const list = inboxCard({
    title: t('briefExample'),
    countKey: { 1: 'pk.sorted', 2: 'f.decided', 3: 'v.answered' }[part],
    statusKeys: { 1: 'pk', 2: 'f', 3: 'v' }[part],
    total: 1,
    entries: [{ ...entry, isNew: () => false }],
    entryBody,
    doneCount: () => (statusOf().status === 'complete' ? 1 : 0),
    statusOf,
    onSelect: () => { flags.selected = true; },
  });
  const card = answerCard({
    ...cardOpts,
    item,
    answers: local,
    disabled: false,
    onChange: (field, v) => {
      (local[item] ||= {})[field] = v;
      card.refresh();
      list.update(item);
    },
    footerLeft: h('p', { class: 'pk-save' }, t('pk.exampleSave')),
    showNext: false,
  });
  list.update(item);
  const aids = aidsColumn(ctx, part);
  root.append(pkLayout(`pk--brief pk--brief-${part}`, [intro, list.el], [doc, card.el, hint], aids));

  const tour = createTutorial({
    steps: tutorialSteps(ctx, part, { list: list.el, doc, card: card.el, hint, aids, startBox, local, item, flags }),
    state: ((ctx.ui.tutorial ||= {})[part] ||= { step: 0, done: false }),
    save: () => ctx.persistUi(),
    announce: (text) => ctx.announce?.(text),
    onFinish: () => {
      replayBtn.hidden = false;
      startBtn.focus({ preventScroll: true });
    },
  });
  replayBtn.hidden = tour.isActive();

  function update() {
    const st = o.state();
    startBtn.disabled = st.waiting;
    if (st.waiting) status.textContent = t('briefWaiting');
    else if (st.autoAt !== null) status.textContent = t('briefAutoStart', { part, time: formatClock(st.autoAt - o.now()) });
    else status.textContent = '';
    tour.tick();
    replayBtn.hidden = tour.isActive();
  }
  update();
  return { tick: update, onAnswer() {}, relock() {}, destroy: () => tour.destroy() };
}

/** Is a tab other than the first one (message, application, offer A) selected in a document card? */
function otherTabOpen(doc) {
  return [...doc.querySelectorAll('[role="tab"]')].slice(1).some((b) => b.getAttribute('aria-selected') === 'true');
}

/**
 * Steps of the tutorial per part (at most 7; part 1 has six). Tasks are done on the example and stay local.
 * @param {object} ctx
 * @param {'1'|'2'|'3'} part
 * @param {{list:HTMLElement, doc:HTMLElement, card:HTMLElement, hint:HTMLElement, aids:HTMLElement, startBox:HTMLElement,
 *          local:object, item:string, flags:{selected:boolean}}} r
 */
function tutorialSteps(ctx, part, r) {
  const set = (f) => {
    const v = r.local[r.item]?.[f];
    return v !== undefined && v !== null && v !== '' && !(Array.isArray(v) && v.length === 0);
  };
  const box = (cls) => r.aids.querySelector(cls);
  const minutes = Math.round((ctx.session.windows?.[part] || 0) / 60);
  const timeText = ctx.session.untimed ? t('tut.timeUntimed', { part }) : t(`tut.time${part}`, { part, min: minutes });
  const listStep = { target: () => r.list, title: t(`tut.list${part}.title`), text: t(`tut.list${part}.text`), task: { label: t(`tut.list${part}.task`), done: () => r.flags.selected } };
  const docStep = { target: () => r.doc, title: t(`tut.doc${part}.title`), text: t(`tut.doc${part}.text`), task: { label: t(`tut.doc${part}.task`), done: () => otherTabOpen(r.doc) } };
  const hintStep = { target: () => r.hint, title: t('tut.hint.title'), text: t('tut.hint.text') };
  const startStep = { target: () => r.startBox, title: t('tut.start.title'), text: timeText };
  if (part === '1') {
    return [
      listStep,
      docStep,
      { target: () => r.card, title: t('tut.card1.title'), text: t('tut.card1.text'), task: { label: t('tut.card1.task'), done: () => ['klasse', 'zustaendigkeit', 'schritt'].every(set) } },
      hintStep,
      { target: () => r.aids, title: t('tut.aids1.title'), text: t('tut.aids1.text'), task: { label: t('tut.aids1.task'), done: () => !!box('.pk-box--hint')?.open } },
      startStep,
    ];
  }
  if (part === '2') {
    return [
      listStep,
      docStep,
      { target: () => r.card, title: t('tut.card2.title'), text: t('tut.card2.text'), task: { label: t('tut.card2.task'), done: () => set('entscheidung') && set('nummer') } },
      hintStep,
      { target: () => r.aids, title: t('tut.aids2.title'), text: t('tut.aids2.text'), task: { label: t('tut.aids2.task'), done: () => !!box('.pk-box--hint')?.open } },
      startStep,
    ];
  }
  return [
    listStep,
    docStep,
    { target: () => r.card, title: t('tut.card3.title'), text: t('tut.card3.text'), task: { label: t('tut.card3.task'), done: () => set('auswahl') } },
    hintStep,
    { target: () => r.aids, title: t('tut.aids3.title'), text: t('tut.aids3.text'), task: { label: t('tut.aids3.task'), done: () => [...r.aids.querySelectorAll('.pk-box')].some((d) => d.open && d.querySelector('.calc')) } },
    startStep,
  ];
}

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Part 3: comparison of offers (Angebotsvergleich) in the layout "Arbeitsplatz":
// questions | warning field, one tab per offer, "Ihre Antwort" | instructions with the procurement guideline,
// calculator with % key, notepad. The offers are shown one at a time, so the participant compares them tab by tab.

import { t } from '../i18n/de.js';
import { V_FIELD, isMulti, options } from '../schema.js';
import { tabCard, docPage, formFields } from './workplace-ui.js';
import { renderListPart } from './workplace.js';

/** Icon of an answer option: amounts (ending with "€") get the euro icon, offers the offer icon. */
export const offerOptionIcon = (opt) => (/€\s*$/.test(opt.label) ? 'euro' : 'offer');

/**
 * The offers as a card with one tab per offer ("Angebot A" …); each tab shows the offer as a document
 * with its fields (unit price, conditions, delivery time, receipt). Starts on the first offer.
 * @param {{columns:{key:string,label:string}[], rows:object[]}} offers first column = offer letter
 */
export function offersCard(offers, { index, total, onPrev = null, onNext = null, exampleNote } = {}) {
  const [first, ...rest] = offers.columns;
  return tabCard({
    label: t('offers'),
    tabsLabel: t('offers'),
    tabs: offers.rows.map((r) => {
      const name = t('v.offer', { x: r[first.key] });
      return {
        id: `offer-${r[first.key]}`,
        label: name,
        icon: 'offer',
        render: () => docPage(name, formFields(rest.map((c) => ({ label: c.label, value: String(r[c.key] ?? '–') })))),
      };
    }),
    position: total ? t('v.position', { n: index + 1, total }) : '',
    prevLabel: t('v.prev'),
    nextLabel: t('v.next'),
    onPrev,
    onNext,
    exampleNote,
    className: 'pk-mail--offers',
  }).el;
}

/** Euro amount of a label ("1.234,56 €" → 1234.56), or null if the label is not an amount. */
function amountOf(label) {
  const m = /^\s*([\d.]+,\d{2})\s*€\s*$/.exec(label);
  return m ? Number(m[1].replace(/\./g, '').replace(',', '.')) : null;
}

/**
 * Fixed display order of the options of part 3 (not shuffled per participant):
 * amounts ascending, otherwise alphabetically ("Angebot A" … "Angebot D").
 */
export function sortOfferOptions(opts) {
  const all = opts.every((o) => amountOf(o.label) !== null);
  return [...opts].sort((a, b) => (all ? amountOf(a.label) - amountOf(b.label) : a.label.localeCompare(b.label, 'de')));
}

/** Answer group of a question: four toggle buttons in a fixed order; 3-1 is multiple choice. */
export function questionGroupSpecs(ctx, q) {
  const multi = isMulti(q.id, V_FIELD);
  return [{
    field: V_FIELD,
    legend: q.text,
    options: sortOfferOptions(options(ctx.content, q.id, V_FIELD)),
    multi,
    hint: multi ? t('multiHint') : undefined,
    icons: offerOptionIcon,
  }];
}

export function renderVergleich(root, ctx) {
  const V = ctx.content.teil3;
  const byId = Object.fromEntries(V.questions.map((q) => [q.id, q]));
  return renderListPart(root, ctx, {
    part: '3',
    items: V.questions.map((q) => q.id),
    uiKey: 'vSelected',
    listTitle: t('questions'),
    countKey: 'v.answered',
    statusKeys: 'v',
    warnOpenKey: 'v.warnOpen',
    warnDoneKey: 'v.warnAllDone',
    answerTitle: t('v.answerTitle'),
    nextLabel: t('v.next'),
    reasonKey: 'finish.reason3',
    finishQuestion: t('finish.questionLast'),
    mainLabel: t('offers'),
    entryOf: (item, i) => ({ id: item, label: t('question', { n: i + 1 }), title: byId[item].text }),
    fieldsOf: () => [V_FIELD],
    groupsOf: (item) => questionGroupSpecs(ctx, byId[item]),
    docCard: (_item, nav) => offersCard(V.offers, nav),
  });
}
